<?php

declare(strict_types=1);

namespace App\Controller;

use App\Content\Academy;
use App\Service\ViewContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Academy: l'elenco delle lezioni e la singola lezione. Rispecchia
 * `GET /academy` e `GET /academy/:slug` di src/routes/site.ts (viste academy()
 * e lesson() di src/views/site.ts).
 */
final class AcademyController extends AbstractController
{
    #[Route(
        '/{_locale}/academy',
        name: 'app_academy',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(Academy $academy, ViewContext $ctx): Response
    {
        return $this->render('page/academy.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'skills' => Academy::SKILL_OF,
            'lessons' => $academy->all($ctx->locale()),
        ]);
    }

    #[Route(
        '/{_locale}/academy/{slug}',
        name: 'app_academy_lesson',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function lesson(string $slug, Academy $academy, ViewContext $ctx): Response
    {
        $lesson = $academy->find($slug, $ctx->locale());
        if (null === $lesson) {
            throw new NotFoundHttpException();
        }

        return $this->render('page/lesson.html.twig', [
            'layout' => $ctx->authenticated() ? 'layout/app.html.twig' : 'layout/site.html.twig',
            'grid' => 'two',
            'skills' => Academy::SKILL_OF,
            'lesson' => $lesson,
        ]);
    }
}
