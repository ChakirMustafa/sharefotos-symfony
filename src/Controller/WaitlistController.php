<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\WaitlistEntry;
use App\Service\Flash;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Iscrizione alla lista d'attesa dalla home. Rispecchia `POST /waitlist` di
 * src/routes/site.ts.
 */
final class WaitlistController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route(
        '/{_locale}/waitlist',
        name: 'app_waitlist',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function join(Request $request, ViewContext $ctx, Flash $flash): RedirectResponse
    {
        $locale = $ctx->locale();
        $back = $this->generateUrl('app_home', ['_locale' => $locale]).'#waitlist';

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        $email = mb_strtolower(trim((string) $request->request->get('email', '')));
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $flash->add('error', 'flash.email_invalid');

            return $this->redirect($back);
        }

        $entry = $this->em->getRepository(WaitlistEntry::class)->findOneBy(['email' => $email]);
        if (!$entry instanceof WaitlistEntry) {
            $entry = (new WaitlistEntry())->setEmail($email)->setSource($locale);
            $this->em->persist($entry);
            $this->em->flush();
        }

        $flash->add('success', 'flash.waitlist_ok');

        return $this->redirect($back);
    }
}
