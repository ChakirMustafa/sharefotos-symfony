<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Photo;
use App\Entity\User;
use App\Repository\PhotoRepository;
use App\Repository\UserRepository;
use App\Service\Feed\FeedBuilder;
use App\Service\Feed\FeedItem;
use App\Service\Relationship;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Profilo pubblico di un autore: intestazione, statistiche, attività recente,
 * foto pubbliche (con ordinamento), e per il proprietario foto private e
 * reazioni. Rispecchia `GET /u/:username` di src/routes/site.ts.
 */
final class ProfileController extends AbstractController
{
    #[Route(
        '/{_locale}/u/{username}',
        name: 'app_profile',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(
        string $username,
        Request $request,
        EntityManagerInterface $em,
        UserRepository $users,
        PhotoRepository $photos,
        FeedBuilder $feed,
        Relationship $friends,
        ViewContext $ctx,
    ): Response {
        $user = $users->findByUsername($username)[0] ?? null;
        if (!$user instanceof User) {
            throw new NotFoundHttpException();
        }

        $me = $ctx->user();
        $own = null !== $me && $me->getId()->equals($user->getId());
        $order = 'top' === $request->query->get('sort') ? 'popular' : 'recent';

        $items = $feed->build(
            $photos->publicFeed(userId: $user->getId()->toRfc4122(), order: $order, limit: 48),
            $me,
        );
        $follows = $users->followCounts($user);

        return $this->render('page/profile.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'user' => $user,
            'own' => $own,
            'order' => $order,
            'items' => $items,
            'counts' => ['followers' => $follows['followers'], 'following' => $follows['following'], 'friends' => $friends->count($user)],
            'reactions_count' => array_sum(array_map(static fn (FeedItem $i): int => $i->likes, $items)),
            'is_following' => null !== $me && !$own && $users->isFollowing($me, $user),
            'rel' => $friends->between($me, $user),
            'can_write' => null !== $me && !$own && null === $user->getBlockedAt(),
            'comments' => $this->comments($em, $user),
            'private_photos' => $own ? $this->privatePhotos($photos, $user) : [],
            'reactions' => $own ? $feed->build($this->reactedPhotos($em, $user), $me) : [],
        ]);
    }

    /**
     * Gli ultimi commenti pubblici scritti dall'utente.
     *
     * @return list<\App\Entity\Comment>
     */
    private function comments(EntityManagerInterface $em, User $user): array
    {
        return $em->createQuery(
            'SELECT c, p FROM App\Entity\Comment c JOIN c.photo p'
            .' WHERE c.user = :u AND c.hidden = false AND p.visibility = :vis AND p.hidden = false'
            .' ORDER BY c.createdAt DESC'
        )->setParameter('u', $user)->setParameter('vis', 'PUBLIC')->setMaxResults(8)->getResult();
    }

    /**
     * Le foto non pubbliche del proprietario.
     *
     * @return list<Photo>
     */
    private function privatePhotos(PhotoRepository $photos, User $user): array
    {
        return array_values(array_filter(
            $photos->forProfile($user->getId()->toRfc4122(), false, 48),
            static fn (Photo $p): bool => 'PUBLIC' !== $p->getVisibility() || $p->isHidden(),
        ));
    }

    /**
     * Le foto pubbliche a cui l'utente ha reagito.
     *
     * @return list<Photo>
     */
    private function reactedPhotos(EntityManagerInterface $em, User $user): array
    {
        return $em->createQuery(
            'SELECT p FROM App\Entity\Photo p JOIN p.user u, App\Entity\Reaction r'
            .' WHERE r.photo = p AND r.user = :u AND p.visibility = :vis AND p.hidden = false AND u.blockedAt IS NULL'
            .' ORDER BY r.createdAt DESC'
        )->setParameter('u', $user)->setParameter('vis', 'PUBLIC')->setMaxResults(48)->getResult();
    }
}
