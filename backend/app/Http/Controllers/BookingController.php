<?php

namespace App\Http\Controllers;

use App\Http\Requests\PurchaseTicketsRequest;
use App\Http\Resources\ScreeningResource;
use App\Models\Screening;
use App\Models\Seat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    private const SEAT_CONFLICT = 'One or more seats have just been taken. Please choose your seats again.';

    public function show(int $screening): JsonResponse
    {
        $screening = Screening::query()->with(['movie', 'hall.cinema'])->findOrFail($screening);
        $this->ensureBookable($screening);

        $seats = $this->seats($screening)->orderBy('row_number')->orderBy('seat_number')->get();

        return response()->json([
            'screening' => new ScreeningResource($screening),
            'price_cents' => $this->priceCents($screening),
            'seats' => $seats->map(fn (Seat $seat): array => [
                'id' => $seat->id,
                ...$this->seatPosition($seat),
                'available' => ! $seat->taken,
            ]),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(PurchaseTicketsRequest $request, int $screening): JsonResponse
    {
        $order = $request->validated();

        try {
            $confirmation = DB::transaction(function () use ($screening, $order): array {
                // Serialize purchases for the same screening and read the current price after locking.
                $screening = Screening::query()->lockForUpdate()->findOrFail($screening);
                $this->ensureBookable($screening);
                $priceCents = $this->priceCents($screening);
                abort_if($priceCents !== (int) $order['price_cents'], 409, 'The ticket price changed. Please review the updated price.');

                $seats = $this->seats($screening)->whereKey($order['seat_ids'])
                    ->orderBy('row_number')->orderBy('seat_number')->get();

                if ($seats->count() !== count($order['seat_ids'])) {
                    throw ValidationException::withMessages([
                        'seat_ids' => 'Select seats from the hall for this screening.',
                    ]);
                }

                abort_if($seats->contains('taken', true), 409, self::SEAT_CONFLICT);

                $booking = $screening->bookings()->create([
                    'customer_email' => $order['email'],
                    'status' => 'confirmed',
                ]);
                $booking->tickets()->createMany($seats->map(fn (Seat $seat): array => [
                    'screening_id' => $screening->id,
                    'seat_id' => $seat->id,
                    'hall_id' => $screening->hall_id,
                    'price' => $screening->price,
                    'status' => 'valid',
                ])->all());

                return [
                    'reference' => 'KIN-'.$booking->id,
                    'screening' => new ScreeningResource($screening->load(['movie', 'hall.cinema'])),
                    'seats' => $seats->map(fn (Seat $seat): array => $this->seatPosition($seat)),
                    'total_cents' => $priceCents * $seats->count(),
                ];
            });
        } catch (UniqueConstraintViolationException $exception) {
            // The database also protects the seat if a different writer bypasses the screening lock.
            if (! str_contains($exception->errorInfo[2] ?? '', 'tickets_valid_seat_unique')) {
                throw $exception;
            }

            abort(409, self::SEAT_CONFLICT);
        }

        return response()->json($confirmation, 201)->header('Cache-Control', 'no-store');
    }

    private function ensureBookable(Screening $screening): void
    {
        abort_if(
            $screening->status !== 'scheduled' || $screening->starts_at->lte(now()),
            409,
            'This screening is no longer available for booking.',
        );
    }

    private function seats(Screening $screening): Builder
    {
        return Seat::query()->where('hall_id', $screening->hall_id)
            ->withExists(['tickets as taken' => fn (Builder $tickets): Builder => $tickets
                ->where('screening_id', $screening->id)->where('status', 'valid')]);
    }

    private function priceCents(Screening $screening): int
    {
        return (int) str_replace('.', '', $screening->price);
    }

    /** @return array{row_number: int, seat_number: int} */
    private function seatPosition(Seat $seat): array
    {
        return ['row_number' => $seat->row_number, 'seat_number' => $seat->seat_number];
    }
}
