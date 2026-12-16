<?php

namespace App\Auth\Application\UseCase;

use App\Auth\Application\DTO\PurgeExpiredTokensResponseDTO;
use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Auth\Domain\Repository\VerificationTokenRepositoryInterface;
use App\Shared\Application\Port\AttemptLimiterInterface;
use DateTimeImmutable;

// Limpieza periódica de los tokens caducados de todos los usuarios (php bin/cli.php purge-expired-tokens,
// pensada para un cron). Las sesiones caducadas solo las borraba un refresh del mismo usuario, y los
// tokens de verificación solo se sustituían al pedir otro: los de quien no volvía se quedaban.
// También borra los contadores de intentos cuya ventana ya pasó: ninguna petición los quita si ese email o esa
// ip no vuelve. El nombre se quedó en "tokens" para no romper los cron que ya llaman al comando.
//
// Sin transacción: cada borrado vale por sí solo, y si uno falla los anteriores ya hicieron su parte. Las
// sesiones usadas y vigentes se quedan, porque son las que delatan una reutilización (ver Refresh).
final class PurgeExpiredTokens {
    public function __construct(
        private readonly RefreshTokenRepositoryInterface $refreshTokenRepository,
        private readonly VerificationTokenRepositoryInterface $verificationTokenRepository,
        private readonly AttemptLimiterInterface $attemptLimiter,
    ){}

    public function execute(): PurgeExpiredTokensResponseDTO {
        $now = new DateTimeImmutable();
        return new PurgeExpiredTokensResponseDTO(
            $this->refreshTokenRepository->deleteAllExpired($now),
            $this->verificationTokenRepository->deleteAllExpired($now),
            $this->attemptLimiter->deleteExpired($now),
        );
    }
}
