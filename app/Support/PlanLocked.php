<?php

namespace App\Support;

use App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Recurso que a conta não tem: a frase diz o plano mais barato que o traz, e a página de erro (ErrorPage) leva o
 * administrador a ele. Desligado para a conta ou para a pessoa, não é questão de plano, e a frase é outra.
 */
final class PlanLocked extends HttpException
{
    public readonly bool $outsidePlan;

    public function __construct(?User $user, string $feature)
    {
        $sentence = PlanLocks::sentence($user, $feature);
        $this->outsidePlan = $sentence !== null;
        parent::__construct(403, $sentence ?? 'Este recurso não está disponível para a sua conta.');
    }
}
