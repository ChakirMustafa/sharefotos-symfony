<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\Notification;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Le notifiche dell'utente: attivita' su foto, commenti, reazioni, licenze,
 * richieste di amicizia e messaggi. Rispecchia `GET /notifications` di
 * src/routes/app.ts e notifications() di src/views/app.ts.
 */
#[IsGranted('ROLE_USER')]
final class NotificationsController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route(
        '/{_locale}/app/notifications',
        name: 'app_notifications',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        /** @var list<Notification> $list */
        $list = $this->em->getRepository(Notification::class)
            ->findBy(['recipient' => $me], ['createdAt' => 'DESC'], 50);

        // Aprire la pagina segna tutto come letto
        $this->em->createQuery('UPDATE App\Entity\Notification n SET n.readAt = :now WHERE n.recipient = :me AND n.readAt IS NULL')
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('me', $me)
            ->execute();

        $rows = [];
        foreach ($list as $n) {
            $rows[] = ['n' => $n, 'href' => $this->href($n, $ctx->locale())];
        }

        return $this->render('page/app/notifications.html.twig', ['grid' => 'two', 'rows' => $rows]);
    }

    /**
     * Destinazione di una notifica. I percorsi sono costruiti a mano come in
     * src/views/app.ts, senza dipendere dalla presenza della rotta.
     */
    private function href(Notification $n, string $locale): string
    {
        $base = '/'.$locale;
        $actor = $n->getActor();
        $photo = $n->getPhoto();
        $detail = (string) $n->getDetail();

        return match ($n->getType()) {
            'follow' => null !== $actor ? $base.'/u/'.$actor->getUsername() : '#',
            'friend_request' => $base.'/app/friends?tab=received',
            'friend_accept' => null !== $actor ? $base.'/u/'.$actor->getUsername() : '#',
            'message' => null !== $actor ? $base.'/app/messages/'.$actor->getUsername() : '#',
            'license' => null !== $photo ? $base.'/app/photo/'.$photo->getId().'#rights' : '#',
            'challenge' => $base.'/challenges/'.$detail,
            'extra_post' => $base.'/app/upload',
            'payment_failed' => $base.'/app/settings#plan',
            'support' => $base.'/app/support/'.$detail,
            'critique', 'critique_rated' => $base.'/app/critique',
            default => str_starts_with($n->getType(), 'support_')
                ? $base.'/app/admin/support/'.$detail
                : (null !== $photo ? $base.'/p/'.$photo->getId() : '#'),
        };
    }
}
