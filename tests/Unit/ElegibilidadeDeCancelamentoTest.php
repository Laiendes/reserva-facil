<?php

use App\Enums\ReservationStatusEnum;
use App\Exceptions\Domain\ReservationForbiddenException;
use App\Exceptions\Domain\ReservationNotCancellableException;
use App\Exceptions\Domain\ReservationNotFoundException;
use App\Models\Reservation;
use App\Models\User;
use App\Repositories\ReservationRepository;
use App\Services\ReservationService;
use App\Support\BusinessClock;
use Illuminate\Support\Carbon;

/*
| US-08 — Elegibilidade do cancelamento na pré-checagem do Service, com double do Repository e relógio mockado.
| Rastreabilidade: CA-08.4 e RN-14. A decisão final com o relógio do banco é testada no Repository (R14).
*/

beforeEach(function () {
    Carbon::setTestNow('2027-01-20T13:00:00Z'); // 10:00 locais
    $this->dono = new User;
    $this->dono->id = 1;
});

afterEach(function () {
    Carbon::setTestNow();
});

function reservaDeTeste(User $dono, string $inicioUtc, string $status = 'confirmed'): Reservation
{
    $reserva = new Reservation;
    $reserva->forceFill([
        'user_id' => $dono->id,
        'starts_at' => Carbon::parse($inicioUtc),
        'ends_at' => Carbon::parse($inicioUtc)->addHour(),
        'status' => ReservationStatusEnum::from($status),
    ]);
    $reserva->id = 10;

    return $reserva;
}

function servico(?Reservation $encontrada, ?Reservation $aoCancelar = null, bool $espera = false): ReservationService
{
    $repositorio = Mockery::mock(ReservationRepository::class);
    $repositorio->shouldReceive('findWithSpace')->with(10)->andReturn($encontrada);

    if ($espera) {
        $repositorio->shouldReceive('cancelIfEligible')->once()->with(10)->andReturn($aoCancelar);
    } else {
        $repositorio->shouldNotReceive('cancelIfEligible');
    }

    return new ReservationService($repositorio, new BusinessClock);
}

it('rejeita quando agora é exatamente o início: a regra exige início estritamente posterior (CA-08.4, RN-14)', function () {
    $servico = servico(reservaDeTeste($this->dono, '2027-01-20T13:00:00Z'));

    expect(fn () => $servico->cancel($this->dono, 10))->toThrow(ReservationNotCancellableException::class);
});

it('rejeita um segundo depois do início, com a reserva começando em minuto cheio (CA-08.4, RN-14)', function () {
    Carbon::setTestNow('2027-01-20T13:00:01Z');
    $servico = servico(reservaDeTeste($this->dono, '2027-01-20T13:00:00Z'));

    expect(fn () => $servico->cancel($this->dono, 10))->toThrow(ReservationNotCancellableException::class);
});

it('é elegível a um minuto antes do início e delega ao Repository (CA-08.1, RN-14)', function () {
    $reserva = reservaDeTeste($this->dono, '2027-01-20T13:01:00Z');
    $cancelada = reservaDeTeste($this->dono, '2027-01-20T13:01:00Z', 'cancelled');

    $resultado = servico($reserva, $cancelada, espera: true)->cancel($this->dono, 10);

    expect($resultado)->toBe($cancelada);
});

it('é elegível um segundo antes do início, com a reserva começando em minuto cheio (RN-14)', function () {
    Carbon::setTestNow('2027-01-20T12:59:59Z');
    $reserva = reservaDeTeste($this->dono, '2027-01-20T13:00:00Z');

    expect(servico($reserva, $reserva, espera: true)->cancel($this->dono, 10))->toBe($reserva);
});

it('rejeita reserva em andamento (CA-08.4)', function () {
    $servico = servico(reservaDeTeste($this->dono, '2027-01-20T12:30:00Z'));

    expect(fn () => $servico->cancel($this->dono, 10))->toThrow(ReservationNotCancellableException::class);
});

it('rejeita reserva passada (CA-08.4)', function () {
    $servico = servico(reservaDeTeste($this->dono, '2027-01-10T13:00:00Z'));

    expect(fn () => $servico->cancel($this->dono, 10))->toThrow(ReservationNotCancellableException::class);
});

it('rejeita reserva já cancelada, ainda que futura (CA-08.4)', function () {
    $servico = servico(reservaDeTeste($this->dono, '2027-01-25T13:00:00Z', 'cancelled'));

    expect(fn () => $servico->cancel($this->dono, 10))->toThrow(ReservationNotCancellableException::class);
});

it('traduz o resultado vazio da atualização condicional em conflito de cancelamento (CA-08.4, R14)', function () {
    $servico = servico(reservaDeTeste($this->dono, '2027-01-20T13:30:00Z'), aoCancelar: null, espera: true);

    expect(fn () => $servico->cancel($this->dono, 10))->toThrow(ReservationNotCancellableException::class);
});

it('reserva inexistente é 404, sem tocar no cancelamento (CA-08.4)', function () {
    expect(fn () => servico(null)->cancel($this->dono, 10))->toThrow(ReservationNotFoundException::class);
});

it('reserva de outro responsável é 403, mesmo inelegível, sem tocar no cancelamento (CA-08.3, RN-08)', function () {
    $outro = new User;
    $outro->id = 2;

    expect(fn () => servico(reservaDeTeste($this->dono, '2027-01-10T13:00:00Z'))->cancel($outro, 10))->toThrow(ReservationForbiddenException::class);
});

it('o Service usa o relógio de negócio mockado, e não o do banco, na pré-checagem (RN-14)', function () {
    Carbon::setTestNow('2027-01-20T14:00:00Z'); // agora passou do início de 13:30Z
    $servico = servico(reservaDeTeste($this->dono, '2027-01-20T13:30:00Z'));

    expect(fn () => $servico->cancel($this->dono, 10))->toThrow(ReservationNotCancellableException::class);
});
