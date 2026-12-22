<?php

declare(strict_types=1);

namespace App\Service;

use App\Catalog\Sections;
use App\Entity\Photo;
use App\Entity\PhotoCategory;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Categorie di una fotografia: un genere e una sottosezione opzionale
 * (stringa vuota = il genere stesso). Rispecchia src/services/categories.ts.
 */
final class Categories
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * Interpreta un valore di modulo come "landscape.sky.sunrise-sunset".
     *
     * @return array{genre: string, section: string}|null
     */
    public function parse(string $path): ?array
    {
        $parts = explode('.', trim($path));
        $genre = (string) array_shift($parts);
        $section = implode('.', $parts);

        if (!\in_array($genre, AppExtension::GENRES, true)) {
            return null;
        }
        if ('' !== $section && !Sections::isSection($genre, $section)) {
            return null;
        }

        return ['genre' => $genre, 'section' => $section];
    }

    /**
     * @param array{genre: string, section: string} $category
     */
    public function toPath(array $category): string
    {
        return '' === $category['section'] ? $category['genre'] : $category['genre'].'.'.$category['section'];
    }

    /**
     * Selezione valida, senza doppioni e al massimo `$max` voci (limite del piano).
     *
     * @param array<array-key, mixed> $list
     *
     * @return list<array{genre: string, section: string}>
     */
    public function clean(array $list, int $max): array
    {
        $out = [];
        $seen = [];
        foreach ($list as $raw) {
            if (!\is_string($raw)) {
                continue;
            }
            $category = $this->parse($raw);
            if (null === $category) {
                continue;
            }
            $path = $this->toPath($category);
            if (isset($seen[$path])) {
                continue;
            }
            $seen[$path] = true;
            $out[] = $category;
            if (\count($out) >= $max) {
                break;
            }
        }

        return $out;
    }

    /**
     * Righe da salvare, nell'ordine scelto.
     *
     * @param list<array{genre: string, section: string}> $list
     *
     * @return list<PhotoCategory>
     */
    public function rows(Photo $photo, array $list): array
    {
        $rows = [];
        foreach ($list as $i => $category) {
            $rows[] = (new PhotoCategory())
                ->setPhoto($photo)
                ->setGenre($category['genre'])
                ->setSection($category['section'])
                ->setPosition($i);
        }

        return $rows;
    }

    /**
     * Sostituisce le categorie di una foto; la prima viene rispecchiata nelle
     * colonne storiche Photo.genre / Photo.section.
     *
     * @param list<array{genre: string, section: string}> $list
     */
    public function set(Photo $photo, array $list): void
    {
        $this->em->createQuery('DELETE FROM App\Entity\PhotoCategory c WHERE c.photo = :photo')
            ->setParameter('photo', $photo)
            ->execute();

        foreach ($this->rows($photo, $list) as $row) {
            $this->em->persist($row);
        }

        $primary = $list[0] ?? null;
        if (null !== $primary) {
            $photo->setGenre($primary['genre']);
            $photo->setSection('' === $primary['section'] ? null : $primary['section']);
        }
        $this->em->flush();
    }

    /**
     * Le categorie salvate, o il genere primario per le foto precedenti.
     *
     * @return list<array{genre: string, section: string}>
     */
    public function forPhoto(Photo $photo): array
    {
        $found = $this->em->getRepository(PhotoCategory::class)->findBy(['photo' => $photo], ['position' => 'ASC']);
        if (!$found) {
            return [['genre' => $photo->getGenre(), 'section' => $photo->getSection() ?? '']];
        }

        return array_map(
            static fn (PhotoCategory $c): array => ['genre' => $c->getGenre(), 'section' => $c->getSection()],
            $found,
        );
    }

    /**
     * I percorsi ("landscape.sky") delle categorie di una foto.
     *
     * @return list<string>
     */
    public function pathsOf(Photo $photo): array
    {
        return array_map(fn (array $c): string => $this->toPath($c), $this->forPhoto($photo));
    }
}
