<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Messaggi flash strutturati: conservano la chiave di traduzione e i
 * parametri, cosi' il template li rende nella lingua della pagina che li
 * mostra. Sostituisce il cookie `si_flash` del progetto Node.
 */
final class Flash
{
    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    /**
     * @param array<string, string|int> $params
     */
    public function add(string $type, string $msg, array $params = []): void
    {
        $session = $this->requestStack->getMainRequest()?->getSession();
        $session?->getFlashBag()->add('app', ['type' => $type, 'msg' => $msg, 'params' => $params]);
    }

    /**
     * Legge e svuota i messaggi accumulati.
     *
     * @return list<array{type: string, msg: string, params: array<string, string|int>}>
     */
    public function pull(): array
    {
        $request = $this->requestStack->getMainRequest();
        if (null === $request || !$request->hasSession()) {
            return [];
        }
        $items = $request->getSession()->getFlashBag()->get('app');

        return array_values(array_filter($items, 'is_array'));
    }
}
