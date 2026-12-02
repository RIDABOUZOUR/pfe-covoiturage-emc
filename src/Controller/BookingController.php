<?php

namespace App\Controller;

use App\Domain\Booking\BookingRefused;
use App\Domain\Booking\BookingRequest;
use App\Domain\Booking\BookTrip;
use App\Domain\Booking\CancelBooking;
use App\Domain\Booking\CancellationRefused;
use App\Domain\Booking\CannotBookOwnTrip;
use App\Domain\Booking\InvalidBookingRequest;
use App\Domain\Booking\NotEnoughSeats;
use App\Domain\Booking\RefundPolicy;
use App\Domain\Booking\RefundQuote;
use App\Domain\Booking\TripNotBookable;
use App\Domain\Money\Dh;
use App\Domain\Payment\CardDetails;
use App\Domain\Payment\InvalidCard;
use App\Domain\Payment\PaymentDeclined;
use App\Domain\Review\ReviewData;
use App\Domain\Review\ReviewDirection;
use App\Domain\Review\ReviewPolicy;
use App\Domain\Review\ReviewRefused;
use App\Domain\Review\SubmitReview;
use App\Domain\Trip\PortionQuoter;
use App\Domain\Trip\TripStatus;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Repository\BookingRepository;
use App\Repository\InvoiceRepository;
use App\Repository\ReviewRepository;
use App\Security\Voter\BookingVoter;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * US-15 : réserver une portion de trajet. La fiche publique mène au récapitulatif, qui confirme en POST.
 *
 * Le récapitulatif porte une clé d'idempotence générée à l'affichage : renvoyer le même formulaire (double
 * clic, retour arrière) ne crée pas de seconde réservation (US-19). Il demande aussi la carte qui paie (US-17). Les règles sont dans BookTrip ; ce
 * contrôleur ne fait qu'afficher leur résultat.
 */
#[IsGranted('IS_AUTHENTICATED')]
final class BookingController extends AbstractController
{
    private const PER_PAGE = 10;

    public function __construct(
        private readonly PortionQuoter $quoter,
        private readonly ClockInterface $clock,
        private readonly RefundPolicy $refundPolicy,
        private readonly WorkflowInterface $bookingStateMachine,
        private readonly ReviewPolicy $reviewPolicy,
        private readonly ReviewRepository $reviews,
        private readonly InvoiceRepository $invoices,
    ) {
    }

    /**
     * US-21 : mes réservations. « À venir » : confirmées dont je ne suis pas descendu ; l'historique : le reste.
     */
    #[Route('/mes-reservations', name: 'app_my_bookings', methods: ['GET'])]
    public function index(Request $request, BookingRepository $bookings, #[CurrentUser] User $user): Response
    {
        $now = $this->clock->now();

        if ('historique' !== $request->query->getString('onglet')) {
            return $this->render('booking/index.html.twig', [
                'tab' => 'upcoming',
                'bookings' => $bookings->findUpcomingForPassenger($user, $now),
            ]);
        }

        $pages = max(1, (int) ceil($bookings->countHistoryForPassenger($user, $now) / self::PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));
        $history = $bookings->findHistoryForPassenger($user, $now, $page, self::PER_PAGE);
        $reviews = $this->reviews->findForBookings($history);
        $reviewable = [];
        foreach ($history as $booking) {
            $reviewable[(int) $booking->getId()] = !isset($reviews[(int) $booking->getId()][ReviewDirection::PassengerToDriver->value])
                && $this->reviewPolicy->allows($user, $booking, ReviewDirection::PassengerToDriver, $now);
        }

        return $this->render('booking/index.html.twig', [
            'tab' => 'history',
            'bookings' => $history,
            'reviewable' => $reviewable,
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    #[Route('/trajets/{id}/reserver', name: 'app_booking_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function new(Trip $trip, Request $request, BookTrip $bookTrip, #[CurrentUser] User $user): Response
    {
        $input = $request->isMethod('POST') ? $request->getPayload() : $request->query;
        $from = $input->getInt('montee');
        $to = $input->getInt('descente');
        $seats = $input->getInt('places', 1);

        if ($request->isMethod('GET')) {
            return $this->recap($trip, $user, $from, $to, $seats, Uuid::v4()->toRfc4122());
        }

        $key = $input->getString('cle');
        if (!$this->isCsrfTokenValid('book-trip-'.$trip->getId(), $input->getString('_token'))) {
            return $this->recap($trip, $user, $from, $to, $seats, $key, 'Le formulaire a expiré. Vérifiez votre réservation et confirmez à nouveau.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            // US-17 : la carte est contrôlée ici, puis débitée par BookTrip. Elle n'est jamais réaffichée.
            $card = CardDetails::fromInput(
                $input->getString('carte_numero'),
                $input->getString('carte_expiration'),
                $input->getString('carte_cvc'),
                $this->clock->now(),
            );
            $booking = $bookTrip($user, new BookingRequest($trip, $from, $to, $seats, $key, $card));
        } catch (InvalidCard|PaymentDeclined $e) {
            // Rien n'est réservé avec cette clé : le passager peut réessayer avec une autre carte.
            return $this->recap($trip, $user, $from, $to, $seats, $key, $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY, canRetry: true);
        } catch (BookingRefused $e) {
            return $this->recap($trip, $user, $from, $to, $seats, $key, $e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash('success', 'Réservation confirmée.');

        return $this->redirectToRoute('app_booking_show', ['reference' => $booking->getReference()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/reservations/{reference}', name: 'app_booking_show', requirements: ['reference' => 'CV-[A-Z0-9]{8}'], methods: ['GET'])]
    #[IsGranted(BookingVoter::VIEW, 'booking')]
    public function show(#[MapEntity(mapping: ['reference' => 'reference'])] Booking $booking, #[CurrentUser] User $user): Response
    {
        return $this->renderShow($booking, $user);
    }

    /**
     * US-24 : le passager note le conducteur, une fois la réservation effectuée, dans les 14 jours.
     */
    #[Route('/reservations/{reference}/avis', name: 'app_booking_review', requirements: ['reference' => 'CV-[A-Z0-9]{8}'], methods: ['POST'])]
    #[IsGranted(BookingVoter::VIEW, 'booking')]
    public function review(#[MapEntity(mapping: ['reference' => 'reference'])] Booking $booking, Request $request, SubmitReview $submitReview, #[CurrentUser] User $user): Response
    {
        $input = $request->getPayload();
        $data = new ReviewData($input->has('note') ? $input->getInt('note') : null, $input->getString('commentaire'));
        if (!$this->isCsrfTokenValid('review-booking-'.$booking->getId(), $input->getString('_token'))) {
            return $this->renderShow($booking, $user, $data, 'Le formulaire a expiré. Vérifiez votre avis et publiez-le à nouveau.');
        }

        try {
            $submitReview($user, $booking, ReviewDirection::PassengerToDriver, $data);
        } catch (ReviewRefused $e) {
            return $this->renderShow($booking, $user, $data, $e->getMessage());
        }
        $this->addFlash('success', 'Merci, votre avis est publié.');

        return $this->redirectToRoute('app_booking_show', ['reference' => $booking->getReference()]);
    }

    private function renderShow(Booking $booking, User $user, ?ReviewData $draft = null, ?string $reviewError = null): Response
    {
        $myReview = $this->reviews->findOneFor($booking, ReviewDirection::PassengerToDriver);

        return $this->render('booking/show.html.twig', [
            'booking' => $booking,
            'cancel_quote' => $this->cancelQuote($booking),
            'my_review' => $myReview,
            'can_review' => null === $myReview && $this->reviewPolicy->allows($user, $booking, ReviewDirection::PassengerToDriver, $this->clock->now()),
            'review_deadline' => $this->reviewPolicy->deadline($booking),
            'review_draft' => $draft,
            'review_error' => $reviewError,
            'invoices' => $this->invoices->findForBooking($booking),
        ], new Response(status: null === $reviewError ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * US-22 : annuler sa réservation. La page montre le montant exact remboursé ; la confirmation l'envoie, et
     * CancelBooking refuse s'il a changé entre-temps.
     */
    #[Route('/reservations/{reference}/annuler', name: 'app_booking_cancel', requirements: ['reference' => 'CV-[A-Z0-9]{8}'], methods: ['GET', 'POST'])]
    #[IsGranted(BookingVoter::CANCEL, 'booking')]
    public function cancel(#[MapEntity(mapping: ['reference' => 'reference'])] Booking $booking, Request $request, CancelBooking $cancelBooking, #[CurrentUser] User $user): Response
    {
        $error = null;
        if ($request->isMethod('POST')) {
            $input = $request->getPayload();
            if (!$this->isCsrfTokenValid('cancel-booking-'.$booking->getId(), $input->getString('_token'))) {
                $error = 'Le formulaire a expiré. Vérifiez le montant et confirmez à nouveau.';
            } else {
                try {
                    $quote = $cancelBooking($user, $booking, $input->getInt('montant', -1));
                    $card = $booking->getCharge()?->getCardLast4();
                    $this->addFlash('success', match (true) {
                        0 === $quote->amountCents => 'Réservation annulée. Aucun remboursement : votre montée était dans moins de 2 h.',
                        null !== $card => \sprintf('Réservation annulée. %s vous seront remboursés sur la carte •••• %s.', Dh::format($quote->amountCents), $card),
                        default => \sprintf('Réservation annulée. %s vous seront remboursés.', Dh::format($quote->amountCents)),
                    });

                    return $this->redirectToRoute('app_booking_show', ['reference' => $booking->getReference()]);
                } catch (CancellationRefused $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $quote = $this->cancelQuote($booking);
        if (null === $quote && null === $error) {
            $error = $this->bookingStateMachine->can($booking, 'cancel_by_passenger')
                ? CancellationRefused::boardingPassed()->getMessage()
                : CancellationRefused::notCancellable()->getMessage();
        }

        return $this->render('booking/cancel.html.twig', [
            'booking' => $booking,
            'quote' => $quote,
            'error' => $error,
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * Le remboursement si le passager annulait maintenant, ou null si sa réservation ne s'annule plus.
     */
    private function cancelQuote(Booking $booking): ?RefundQuote
    {
        if (!$this->bookingStateMachine->can($booking, 'cancel_by_passenger')) {
            return null;
        }
        try {
            return $this->refundPolicy->quote($booking, $this->clock->now());
        } catch (CancellationRefused) {
            return null;
        }
    }

    /**
     * Récapitulatif avant confirmation. Sans erreur à afficher, il annonce d'avance pourquoi la réservation serait
     * refusée (trajet du passager, annulé, parti, plus assez de places) et ne propose alors pas de confirmer.
     */
    private function recap(Trip $trip, User $user, int $from, int $to, int $seats, string $key, ?string $error = null, int $status = Response::HTTP_OK, bool $canRetry = false): Response
    {
        $last = \count($trip->getStops()) - 1;
        $validPortion = $from >= 0 && $to <= $last && $to > $from;
        $validSeats = $seats >= 1 && $seats <= BookingRequest::MAX_SEATS;
        $quote = $validPortion && $validSeats ? $this->quoter->quote($trip, $from, $to, $seats) : null;

        // Mêmes messages que BookTrip, qui revérifiera tout à la confirmation.
        $refusal = match (true) {
            $trip->getDriver()->getId() === $user->getId() => new CannotBookOwnTrip(),
            TripStatus::Cancelled === $trip->getStatus() => TripNotBookable::cancelled(),
            TripStatus::Published !== $trip->getStatus() => TripNotBookable::departed(),
            !$validSeats => InvalidBookingRequest::seats(),
            !$validPortion => InvalidBookingRequest::portion(),
            !\in_array($from, $this->quoter->boardingOptions($trip, $this->clock->now()), true) => TripNotBookable::boardingPassed(),
            null !== $quote && !$quote->hasEnoughSeats() => new NotEnoughSeats($quote->freeSeats),
            default => null,
        };
        $error ??= $refusal?->getMessage();

        return $this->render('booking/new.html.twig', [
            'trip' => $trip,
            'quote' => $quote,
            'from' => $from,
            'to' => $to,
            'seats' => $seats,
            'idempotency_key' => $key,
            'error' => $error,
            'can_confirm' => null !== $quote && (null === $error || $canRetry),
        ], new Response(status: $status));
    }
}
