<?php

namespace App\Twig;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class ViteExtension extends AbstractExtension
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $manifest;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
    ) {
        $this->manifest = $this->readManifest();
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('vite_js', $this->viteJs(...)),
            new TwigFunction('vite_css', $this->viteCss(...)),
            new TwigFunction('vite_is_dev', $this->viteIsDev(...)),
        ];
    }

    public function viteJs(string $entry): string
    {
        $file = $this->manifest[$entry]['file'] ?? null;

        return \is_string($file) ? '/build/'.$file : '';
    }

    /**
     * @return list<string>
     */
    public function viteCss(string $entry): array
    {
        $css = $this->manifest[$entry]['css'] ?? [];

        return array_map(static fn (string $file): string => '/build/'.$file, $css);
    }

    public function viteIsDev(): bool
    {
        return null === $this->manifest;
    }

    /**
     * @return array<string, array<string, mixed>>|null
     */
    private function readManifest(): ?array
    {
        $path = $this->projectDir.'/public/build/.vite/manifest.json';
        if (!is_file($path)) {
            return null;
        }

        $manifest = json_decode((string) file_get_contents($path), true);

        return \is_array($manifest) ? $manifest : null;
    }
}
