<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Indirizza la radice del sito alla versione nella lingua predefinita.
 */
final class RootController extends AbstractController
{
    #[Route('/', name: 'app_root')]
    public function index(#[Autowire('%app.default_locale%')] string $defaultLocale): RedirectResponse
    {
        return $this->redirectToRoute('app_home', ['_locale' => $defaultLocale]);
    }
}
