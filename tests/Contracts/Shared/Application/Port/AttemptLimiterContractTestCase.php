<?php

declare(strict_types=1);

namespace Tests\Contracts\Shared\Application\Port;

use App\Shared\Application\Port\AttemptLimiterInterface;
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Lo que promete AttemptLimiterInterface, para el adaptador de MySQL y para el fake. Deja pasar `max` intentos
 * por ventana; el siguiente lanza, con los segundos que faltan. Con varios límites cuenta en orden y se para en
 * el primero superado: los de detrás no se enteran de ese intento.
 */
abstract class AttemptLimiterContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected AttemptLimiterInterface $limiter;

    abstract protected function createLimiter(): AttemptLimiterInterface;

    /** Como si hubiera pasado la ventana de todos los contadores guardados. */
    abstract protected function letEveryWindowPass(): void;

    protected function setUp(): void
    {
        $this->limiter = $this->createLimiter();
    }

    #[Test]
    public function it_lets_the_maximum_pass_and_rejects_the_next_one(): void
    {
        $limit = new AttemptLimit('login', 'ana', 3, 900);

        $this->hitTimes(3, $limit);

        $this->assertIsRejectedBy('login', $limit);
        $this->assertIsRejectedBy('login', $limit);
    }

    #[Test]
    public function the_rejection_says_how_many_seconds_are_left(): void
    {
        $limit = new AttemptLimit('login', 'ana', 1, 900);
        $this->limiter->hit($limit);

        $error = $this->rejectionOf($limit);

        // El reloj avanza entre los dos intentos: unos segundos de margen, no más.
        self::assertLessThanOrEqual(900, $error->retryAfterSeconds());
        self::assertGreaterThan(890, $error->retryAfterSeconds());
    }

    #[Test]
    public function each_subject_and_each_name_have_their_own_counter(): void
    {
        $this->hitTimes(1, new AttemptLimit('login', 'ana', 1, 900));

        $this->limiter->hit(new AttemptLimit('login', 'beto', 1, 900));
        $this->limiter->hit(new AttemptLimit('registro', 'ana', 1, 900));

        $this->assertIsRejectedBy('login', new AttemptLimit('login', 'ana', 1, 900));
    }

    #[Test]
    public function when_the_window_passes_it_starts_counting_again_from_zero(): void
    {
        $limit = new AttemptLimit('login', 'ana', 2, 900);
        $this->hitTimes(2, $limit);
        $this->assertIsRejectedBy('login', $limit);

        $this->letEveryWindowPass();

        $this->hitTimes(2, $limit);
        $error = $this->rejectionOf($limit);
        self::assertGreaterThan(890, $error->retryAfterSeconds(), 'la ventana nueva dura entera');
    }

    /** Si el intento rechazado contara en los demás, una sola ip podría gastar el cupo de toda la cuenta. */
    #[Test]
    public function it_stops_at_the_first_limit_exceeded_and_the_ones_behind_do_not_count_that_attempt(): void
    {
        $first = new AttemptLimit('primero', 'ana', 1, 900);
        $second = new AttemptLimit('segundo', 'ana', 2, 900);
        $this->limiter->hit($first, $second);

        $this->assertIsRejectedBy('primero', $first, $second);
        $this->assertIsRejectedBy('primero', $first, $second);

        $this->limiter->hit($second);
        $this->assertIsRejectedBy('segundo', $second);
    }

    #[Test]
    public function a_limit_behind_another_that_still_has_room_is_enforced_too(): void
    {
        $roomy = new AttemptLimit('holgado', 'ana', 10, 900);
        $tight = new AttemptLimit('justo', 'ana', 1, 900);
        $this->limiter->hit($roomy, $tight);

        $this->assertIsRejectedBy('justo', $roomy, $tight);
    }

    #[Test]
    public function clearing_a_counter_frees_only_that_one(): void
    {
        $ana = new AttemptLimit('login', 'ana', 1, 900);
        $beto = new AttemptLimit('login', 'beto', 1, 900);
        $this->limiter->hit($ana);
        $this->limiter->hit($beto);

        $this->limiter->clear($ana);

        $this->limiter->hit($ana);
        $this->assertIsRejectedBy('login', $beto);
    }

    #[Test]
    public function clearing_a_counter_that_does_not_exist_does_nothing(): void
    {
        $limit = new AttemptLimit('login', 'ana', 1, 900);

        $this->limiter->clear($limit);

        $this->limiter->hit($limit);
        $this->assertIsRejectedBy('login', $limit);
    }

    #[Test]
    public function it_deletes_the_counters_whose_window_passed_and_says_how_many(): void
    {
        $short = new AttemptLimit('corto', 'ana', 1, 60);
        $long = new AttemptLimit('largo', 'ana', 1, 3600);
        $this->limiter->hit($short, $long);
        $this->limiter->hit(new AttemptLimit('corto', 'beto', 1, 60));

        self::assertSame(0, $this->limiter->deleteExpired(new DateTimeImmutable()));
        self::assertSame(2, $this->limiter->deleteExpired(new DateTimeImmutable('+10 minutes')));
        self::assertSame(0, $this->limiter->deleteExpired(new DateTimeImmutable('+10 minutes')));

        $this->limiter->hit($short);
        $this->assertIsRejectedBy('largo', $long);
    }

    private function hitTimes(int $times, AttemptLimit $limit): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->limiter->hit($limit);
        }
    }

    private function rejectionOf(AttemptLimit ...$limits): TooManyAttemptsException
    {
        $error = $this->catchFrom(fn () => $this->limiter->hit(...$limits));
        self::assertInstanceOf(TooManyAttemptsException::class, $error, 'se esperaba que el límite rechazara el intento');

        return $error;
    }

    private function assertIsRejectedBy(string $name, AttemptLimit ...$limits): void
    {
        self::assertStringContainsString($name, $this->rejectionOf(...$limits)->getMessage());
    }
}
