<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Router;

use App\Auth\Infrastructure\Controllers\AccountConfirmController;
use App\Auth\Infrastructure\Controllers\ResetPasswordController;
use App\Auth\Infrastructure\Controllers\VerifyResetPasswordTokenController;
use App\Auth\Infrastructure\Router\AuthRouter;
use App\Shared\Infrastructure\Http\Exception\InvalidPathException;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Router\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Las tres rutas que reciben un token de verificación (confirmar la cuenta, comprobar el token de
 * recuperación, cambiar la contraseña) solo existen por POST.
 *
 * Un GET no lleva cuerpo, así que el token tendría que ir en la URL, y el servidor web escribe la URL entera
 * en su registro de accesos. Que el GET no exista (404) es lo que impide volver a ese camino.
 *
 * Son rutas públicas, sin middleware: quien llega desde el enlace de un correo no tiene sesión.
 */
#[CoversClass(AuthRouter::class)]
#[UsesClass(Router::class)]
final class TokenRoutesTest extends TestCase
{
    /** @param class-string<HandlerInterface> $controller */
    #[Test]
    #[DataProvider('tokenRoutes')]
    public function a_token_route_is_served_by_its_controller_on_post(string $path, string $controller): void
    {
        $expected = ['controller' => $controller];

        self::assertSame($expected, AuthRouter::router('POST', $path));
        self::assertSame($expected, Router::resolve('POST', $path));
    }

    #[Test]
    #[DataProvider('tokenPaths')]
    public function a_token_route_does_not_exist_on_get(string $path): void
    {
        self::assertNull(AuthRouter::router('GET', $path));

        $this->expectException(InvalidPathException::class);
        Router::resolve('GET', $path);
    }

    /** @return array<string, array{string, class-string<HandlerInterface>}> */
    public static function tokenRoutes(): array
    {
        return [
            'confirmar la cuenta' => ['/auth/confirm', AccountConfirmController::class],
            'comprobar el token de recuperación' => ['/auth/verify-reset-token', VerifyResetPasswordTokenController::class],
            'cambiar la contraseña' => ['/auth/reset-password', ResetPasswordController::class],
        ];
    }

    /** @return array<string, array{string}> las mismas rutas, solo con la ruta */
    public static function tokenPaths(): array
    {
        return array_map(static fn(array $route): array => [$route[0]], self::tokenRoutes());
    }
}
