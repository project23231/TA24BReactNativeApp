<?php

namespace Tests\Feature;

use App\Models\Cinema;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Screening;
use App\Models\Seat;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TicketPurchaseTest extends TestCase
{
    use DatabaseTransactions;

    private Screening $screening;

    private Seat $firstSeat;

    private Seat $secondSeat;

    protected function setUp(): void
    {
        parent::setUp();

        $hall = Hall::factory()->for(Cinema::factory())->create();
        $this->screening = Screening::factory()->for($hall)->for(Movie::factory())->create([
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHours(3),
            'price' => '8.55',
            'status' => 'scheduled',
        ]);
        $this->firstSeat = Seat::factory()->for($hall)->create(['row_number' => 1, 'seat_number' => 1]);
        $this->secondSeat = Seat::factory()->for($hall)->create(['row_number' => 1, 'seat_number' => 2]);
    }

    public function test_guest_purchases_two_seats_and_receives_a_booking_reference(): void
    {
        $this->getJson($this->path('checkout'))->assertOk()
            ->assertJsonPath('screening.id', $this->screening->id)
            ->assertJsonPath('price_cents', 855)
            ->assertJsonPath('seats.0.available', true);

        $response = $this->postJson($this->path('bookings'), $this->order([
            $this->firstSeat->id, $this->secondSeat->id,
        ]))->assertCreated()
            ->assertJsonPath('total_cents', 1710)
            ->assertJsonCount(2, 'seats');

        $booking = $this->screening->bookings()->sole();
        $response->assertJsonPath('reference', 'KIN-'.$booking->id);
        $this->assertSame('guest@example.com', $booking->customer_email);
        $this->assertNull($booking->user_id);
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame(['8.55', '8.55'], $booking->tickets()->get()->pluck('price')->all());

        $this->getJson($this->path('checkout'))->assertOk()
            ->assertJsonPath('seats.0.available', false)
            ->assertJsonPath('seats.1.available', false);
    }

    public function test_conflicting_order_saves_neither_a_booking_nor_its_free_seat(): void
    {
        $this->postJson($this->path('bookings'), $this->order([$this->firstSeat->id]))->assertCreated();
        $this->postJson($this->path('bookings'), $this->order([
            $this->firstSeat->id, $this->secondSeat->id,
        ]))->assertConflict();

        $this->assertSame(1, $this->screening->bookings()->count());
        $this->assertSame(1, $this->screening->tickets()->count());
        $this->getJson($this->path('checkout'))->assertJsonPath('seats.1.available', true);
    }

    public function test_database_enforces_one_valid_ticket_per_seat_and_screening(): void
    {
        $this->postJson($this->path('bookings'), $this->order([$this->firstSeat->id]))->assertCreated();
        $ticket = $this->screening->tickets()->sole();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->expectExceptionMessage('tickets_valid_seat_unique');

        DB::transaction(fn () => $ticket->replicate()->save());
    }

    public function test_cancelled_ticket_and_ticket_for_another_screening_leave_the_seat_available(): void
    {
        $this->postJson($this->path('bookings'), $this->order([$this->firstSeat->id]))->assertCreated();
        $this->screening->tickets()->update(['status' => 'cancelled']);
        $this->postJson($this->path('bookings'), $this->order([$this->firstSeat->id]))->assertCreated();

        $later = Screening::factory()->for($this->screening->hall)->for($this->screening->movie)->create([
            'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHours(3),
            'price' => '8.55', 'status' => 'scheduled',
        ]);
        $this->postJson("/api/screenings/{$later->id}/bookings", $this->order([$this->firstSeat->id]))
            ->assertCreated();
    }

    public function test_invalid_email_repeated_seat_or_seat_from_another_hall_is_rejected(): void
    {
        $otherSeat = Seat::factory()->create();
        $order = $this->order([$this->firstSeat->id]);

        $this->postJson($this->path('bookings'), [...$order, 'email' => 'invalid'])->assertUnprocessable();
        $this->postJson($this->path('bookings'), $this->order([]))->assertUnprocessable();
        $this->postJson($this->path('bookings'), $this->order([
            $this->firstSeat->id, (string) $this->firstSeat->id,
        ]))->assertUnprocessable();
        $this->postJson($this->path('bookings'), $this->order([$otherSeat->id]))->assertUnprocessable();
        $this->assertSame(0, $this->screening->bookings()->count());
    }

    public function test_checkout_requires_the_price_the_visitor_reviewed(): void
    {
        $this->getJson($this->path('checkout'))->assertJsonPath('price_cents', 855);
        $this->screening->update(['price' => '9.00']);

        $order = $this->order([$this->firstSeat->id]);
        $this->postJson($this->path('bookings'), $order)->assertConflict();
        $this->assertSame(0, $this->screening->bookings()->count());

        $this->postJson($this->path('bookings'), [...$order, 'price_cents' => 900])
            ->assertCreated()->assertJsonPath('total_cents', 900);
    }

    public function test_cancelled_and_started_screenings_cannot_be_purchased(): void
    {
        $order = $this->order([$this->firstSeat->id]);
        $this->screening->update(['status' => 'cancelled']);
        $this->getJson($this->path('checkout'))->assertConflict();
        $this->postJson($this->path('bookings'), $order)->assertConflict();

        $this->screening->update(['status' => 'scheduled', 'starts_at' => now()]);
        $this->getJson($this->path('checkout'))->assertConflict();
        $this->postJson($this->path('bookings'), $order)->assertConflict();
        $this->assertSame(0, $this->screening->bookings()->count());
    }

    private function path(string $action): string
    {
        return "/api/screenings/{$this->screening->id}/{$action}";
    }

    private function order(array $seatIds): array
    {
        return ['email' => 'guest@example.com', 'seat_ids' => $seatIds, 'price_cents' => 855];
    }
}
