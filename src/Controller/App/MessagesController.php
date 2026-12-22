<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Service\Messages;
use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Pagina dei messaggi nell'area autenticata: elenco delle conversazioni e
 * conversazione scelta. Rispecchia `messagePages` di src/routes/messages.ts e
 * la vista inbox() di src/views/messages.ts.
 */
#[IsGranted('ROLE_USER')]
final class MessagesController extends AbstractController
{
    public function __construct(private readonly Messages $messages)
    {
    }

    #[Route(
        '/{_locale}/app/messages/{username?}',
        name: 'app_messages',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(?string $username, ViewContext $ctx): Response
    {
        $me = $ctx->user();

        // Il componente di chat ricostruisce gli URL unendo un prefisso a un
        // username; li' servono le due basi con il segnaposto rimosso.
        $msgBase = $this->generateUrl('app_messages', ['_locale' => $ctx->locale()]).'/';
        $userBase = str_replace('__u__', '', $this->generateUrl('app_profile', ['_locale' => $ctx->locale(), 'username' => '__u__']));

        return $this->render('page/app/messages.html.twig', [
            'grid' => 'two',
            'selected' => $username ?? '',
            'rows' => $this->messages->conversations($me),
            'msg_base' => $msgBase,
            'user_base' => $userBase,
        ]);
    }
}
