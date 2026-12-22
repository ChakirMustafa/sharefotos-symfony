<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Disiscrizione dalle e-mail di notifica. Il collegamento firmato funziona
 * senza accesso e i client di posta possono inviarlo direttamente in POST
 * (disiscrizione con un clic). Rispecchia `/email/unsubscribe` di
 * src/routes/site.ts.
 */
final class UnsubscribeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
    ) {
    }

    #[Route(
        '/{_locale}/email/unsubscribe',
        name: 'app_unsubscribe',
        methods: ['GET', 'POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function unsubscribe(Request $request, ViewContext $ctx): Response
    {
        $user = $this->signedUser($request);
        $done = false;

        if ($request->isMethod('POST')) {
            $user->setEmailNotify(false);
            $this->em->flush();
            $done = true;
        }

        return $this->render('page/unsubscribe.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'user' => $user,
            'done' => $done,
        ]);
    }

    /** Utente indicato dal collegamento, solo se la firma corrisponde. */
    private function signedUser(Request $request): User
    {
        $id = (string) $request->query->get('u', '');
        $signature = (string) $request->query->get('s', '');

        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException();
        }

        if ('' === $signature || !hash_equals($this->token($id), $signature)) {
            throw new NotFoundHttpException();
        }

        $user = $this->em->find(User::class, $uuid);
        if (!$user instanceof User) {
            throw new NotFoundHttpException();
        }

        return $user;
    }

    /** Firma del collegamento: HMAC-SHA256 dell'identificativo, in base64url. */
    private function token(string $userId): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'unsubscribe:'.$userId, $this->secret, true)), '+/', '-_'), '=');
    }
}
