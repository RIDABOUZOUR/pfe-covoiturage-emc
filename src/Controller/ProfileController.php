<?php

namespace App\Controller;

use App\Domain\Account\PublicProfileReader;
use App\Entity\User;
use App\Repository\ReviewRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * US-26 : profil public d'un membre, ouvert aux visiteurs. Il ne montre que le nom public, les notes, les
 * trajets effectués et annulés et les avis reçus : jamais l'email ni le téléphone.
 */
final class ProfileController extends AbstractController
{
    private const PER_PAGE = 10;

    #[Route('/membres/{id}', name: 'app_profile', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(User $member, Request $request, PublicProfileReader $reader, ReviewRepository $reviews, ClockInterface $clock): Response
    {
        $pages = max(1, (int) ceil($reviews->countReceived($member) / self::PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));

        return $this->render('profile/show.html.twig', [
            'profile' => $reader->read($member, $clock->now()),
            'reviews' => $reviews->findReceived($member, $page, self::PER_PAGE),
            'page' => $page,
            'pages' => $pages,
        ]);
    }
}
