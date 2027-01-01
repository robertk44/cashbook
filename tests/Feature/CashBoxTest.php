<?php

use App\Models\Booking;
use App\Models\CashBox;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cashbox = CashBox::create(['name' => 'Klassenkasse', 'balance' => 100]);
    $this->category = Category::create(['name' => 'Ausflug']);
});

test('guests see the overview but cannot book', function () {
    $this->get('/')->assertOk()->assertSee('Klassenkasse')->assertDontSee('Neue Buchung');
    $this->get("/cashboxes/{$this->cashbox->id}")->assertRedirect('/login');
    $this->post("/cashboxes/{$this->cashbox->id}/bookings")->assertRedirect('/login');
});

test('all pages render for a logged in user', function () {
    $booking = Booking::create([
        'description' => 'Zoo', 'amount' => -5, 'booking_date' => now(),
        'cash_box_id' => $this->cashbox->id, 'category_id' => $this->category->id,
    ]);
    $this->actingAs(User::factory()->create());

    foreach ([
        '/', '/cashboxes/create', "/cashboxes/{$this->cashbox->id}",
        "/cashboxes/{$this->cashbox->id}/bookings/create", "/bookings/{$booking->id}",
        '/categories', '/categories/create',
    ] as $url) {
        $this->get($url)->assertOk();
    }
});

test('outgoing booking with receipt changes the balance and can be deleted', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create());

    $this->post("/cashboxes/{$this->cashbox->id}/bookings", [
        'description' => 'Eintritt', 'amount_type' => 'outgoing', 'amount' => '12.50',
        'booking_date' => now()->toDateString(), 'category_id' => $this->category->id,
        'receipt_image' => UploadedFile::fake()->image('beleg.png', 3000, 1500),
    ])->assertSessionHasNoErrors()->assertRedirect('/');

    $booking = Booking::sole();
    expect($booking->amount)->toBe('-12.50')
        ->and($this->cashbox->fresh()->balance)->toBe('87.50');

    Storage::disk('public')->assertExists($booking->receipt_image);
    $size = getimagesizefromstring(Storage::disk('public')->get($booking->receipt_image));
    expect([$size[0], $size[1], $size['mime']])->toBe([2000, 1000, 'image/jpeg']);

    $this->delete("/bookings/{$booking->id}")->assertRedirect('/');
    expect($this->cashbox->fresh()->balance)->toBe('100.00');
    Storage::disk('public')->assertMissing($booking->receipt_image);
});

test('income booking has no category', function () {
    $this->actingAs(User::factory()->create());

    $this->post("/cashboxes/{$this->cashbox->id}/bookings", [
        'description' => 'Einzahlung', 'amount_type' => 'income', 'amount' => '20',
        'booking_date' => now()->toDateString(), 'category_id' => $this->category->id,
    ])->assertRedirect('/');

    expect(Booking::sole()->category_id)->toBeNull()
        ->and($this->cashbox->fresh()->balance)->toBe('120.00');
});
