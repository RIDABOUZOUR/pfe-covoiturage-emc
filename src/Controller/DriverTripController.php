<?php

namespace App\Controller;

use App\Domain\Review\ReviewData;
use App\Domain\Review\ReviewDirection;
use App\Domain\Review\ReviewPolicy;
use App\Domain\Review\ReviewRefused;
use App\Domain\Review\SubmitReview;
use App\Domain\Trip\CancelTrip;
use App\Domain\Trip\CancelTripData;
use App\Domain\Trip\EditTrip;
use App\Domain\Trip\InvalidTripPlan;
use App\Domain\Trip\TripBookedMeanwhile;
use App\Domain\Trip\TripData;
use App\Domain\Trip\TripMapReader;
use App\Domain\Trip\TripNotCancellable;
use App\Domain\Trip\TripNotEditable;
use App\Domain\Trip\VehicleNotAvailable;
use App\Entity\Booking;
use App\Entity\Trip;
use App\Entity\User;
use App\Form\CancelTripType;
use App\Form\TripType;
use App\Repository\BookingRepository;
use App\Repository\ReviewRepository;
use App\Repository\TripRepository;
use App\Security\Voter\TripVoter;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * US-10 : l'espace conducteur. Pas besoin d'avoir encore un véhicule : un ancien conducteur garde son historique.
 */
#[IsGranted('IS_AUTHENTICATED')]
#[Route('/mes-trajets')]
final class DriverTripController extends AbstractController
{
    private const PER_PAGE = 10;

    #[Route('', name: 'app_driver_trips', methods: ['GET'])]
    public function index(Request $request, TripRepository $trips, ClockInterface $clock, #[CurrentUser] User $user): Response
    {
        $now = $clock->now();

        if ('historique' !== $request->query->getString('onglet')) {
            return $this->render('driver_trip/index.html.twig', [
                'tab' => 'upcoming',
                'trips' => $trips->findUpcomingForDriver($user, $now),
                'cancelled' => $trips->countCancelledByDriver($user),
            ]);
        }

        $pages = max(1, (int) ceil($trips->countHistoryForDriver($user, $now) / self::PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));

        return $this->render('driver_trip/index.html.twig', [
            'tab' => 'history',
            'trips' => $trips->findHistoryForDriver($user, $now, $page, self::PER_PAGE),
            'page' => $page,
            'pages' => $pages,
            'cancelled' => $trips->countCancelledByDriver($user),
        ]);
    }

    #[Route('/{id}', name: 'app_driver_trip_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(TripVoter::MANAGE, 'trip')]
    public function show(Trip $trip, BookingRepository $bookings, ReviewRepository $reviews, ReviewPolicy $reviewPolicy, ClockInterface $clock, TripMapReader $maps, #[CurrentUser] User $user): Response
    {
        $passengers = $bookings->findPassengersForTrip($trip);
        $given = $reviews->findForBookings($passengers);
        $myReviews = [];
        $reviewable = [];
        foreach ($passengers as $booking) {
            $id = (int) $booking->getId();
            $myReviews[$id] = $given[$id][ReviewDirection::DriverToPassenger->value] ?? null;
            $reviewable[$id] = null === $myReviews[$id] && $reviewPolicy->allows($user, $booking, ReviewDirection::DriverToPassenger, $clock->now());
        }

        return $this->render('driver_trip/show.html.twig', [
            'trip' => $trip,
            'bookings' => $passengers,
            'my_reviews' => $myReviews,
            'reviewable' => $reviewable,
            'show_reviews' => [] !== array_filter($myReviews) || \in_array(true, $reviewable, true),
            'map' => $maps->read($trip),
        ]);
    }

    /**
     * US-25 : le conducteur note un passager de son trajet effectué, dans les 14 jours.
     */
    #[Route('/{id}/passagers/{reference}/avis', name: 'app_driver_review', requirements: ['id' => '\d+', 'reference' => 'CV-[A-Z0-9]{8}'], methods: ['GET', 'POST'])]
    #[IsGranted(TripVoter::MANAGE, 'trip')]
    public function review(Trip $trip, #[MapEntity(mapping: ['reference' => 'reference'])] Booking $booking, Request $request, SubmitReview $submitReview, ReviewRepository $reviews, ReviewPolicy $reviewPolicy, ClockInterface $clock, #[CurrentUser] User $user): Response
    {
        if ($booking->getTrip() !== $trip) {
            throw $this->createNotFoundException('Cette réservation n\'est pas sur ce trajet.');
        }

        $error = null;
        $data = new ReviewData();
        if ($request->isMethod('POST')) {
            $input = $request->getPayload();
            $data = new ReviewData($input->has('note') ? $input->getInt('note') : null, $input->getString('commentaire'));
            if (!$this->isCsrfTokenValid('review-passenger-'.$booking->getId(), $input->getString('_token'))) {
                $error = 'Le formulaire a expiré. Vérifiez votre avis et publiez-le à nouveau.';
            } else {
                try {
                    $submitReview($user, $booking, ReviewDirection::DriverToPassenger, $data);
                    $this->addFlash('success', \sprintf('Merci, votre avis sur %s est publié.', $booking->getPassenger()->getPublicName()));

                    return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
                } catch (ReviewRefused $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $existing = $reviews->findOneFor($booking, ReviewDirection::DriverToPassenger);
        if (null === $error && null === $existing) {
            try {
                $reviewPolicy->check($user, $booking, ReviewDirection::DriverToPassenger, $clock->now());
            } catch (ReviewRefused $e) {
                $error = $e->getMessage();
            }
        }

        return $this->render('driver_trip/review.html.twig', [
            'trip' => $trip,
            'booking' => $booking,
            'existing' => $existing,
            'can_review' => null === $existing && $reviewPolicy->allows($user, $booking, ReviewDirection::DriverToPassenger, $clock->now()),
            'deadline' => $reviewPolicy->deadline($booking),
            'draft' => $data,
            'error' => $error,
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }

    /**
     * US-11 : modifier un trajet. Tout est modifiable sans réservation ; ensuite, seulement les horaires.
     */
    #[Route('/{id}/modifier', name: 'app_driver_trip_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(TripVoter::EDIT, 'trip')]
    public function edit(Trip $trip, Request $request, EditTrip $editTrip, #[CurrentUser] User $user): Response
    {
        $locked = $trip->hasBookings();
        $data = TripData::fromTrip($trip);
        $form = $this->createForm(TripType::class, $data, ['driver' => $user, 'locked' => $locked]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $rescheduled = $editTrip($user, $trip, $data);
                $this->addFlash('success', $rescheduled ? 'Horaires décalés : les passagers seront prévenus par email.' : 'Trajet modifié.');

                return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
            } catch (VehicleNotAvailable $e) {
                $form->get('vehicle')->addError(new FormError($e->getMessage()));
            } catch (InvalidTripPlan $e) {
                foreach ($e->violations as $violation) {
                    $form->addError(new FormError((string) $violation->getMessage()));
                }
            } catch (TripBookedMeanwhile|TripNotEditable $e) {
                $this->addFlash('error', $e->getMessage());

                return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
            }
        }

        return $this->render('driver_trip/edit.html.twig', ['trip' => $trip, 'form' => $form, 'locked' => $locked]);
    }

    /**
     * US-12 : annuler un trajet avant son départ, après confirmation, avec un motif facultatif.
     */
    #[Route('/{id}/annuler', name: 'app_driver_trip_cancel', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(TripVoter::CANCEL, 'trip')]
    public function cancel(Trip $trip, Request $request, CancelTrip $cancelTrip, TripRepository $trips, BookingRepository $bookings, #[CurrentUser] User $user): Response
    {
        $data = new CancelTripData();
        $form = $this->createForm(CancelTripType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $cancelTrip($user, $trip, $data);
                $this->addFlash('success', 'Trajet annulé : les passagers seront prévenus et remboursés.');
            } catch (TripNotCancellable $e) {
                $this->addFlash('error', $e->getMessage());
            }

            return $this->redirectToRoute('app_driver_trip_show', ['id' => $trip->getId()]);
        }

        return $this->render('driver_trip/cancel.html.twig', [
            'trip' => $trip,
            'form' => $form,
            'cancelled_after' => $trips->countCancelledByDriver($user) + 1,
            'bookings' => $bookings->findConfirmedForTrip($trip),
        ]);
    }
}
