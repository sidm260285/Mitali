<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\CashTransaction;
use App\Models\RfidCard;
use App\Models\Session;
use App\Models\SessionAge;
use App\Models\SessionBatch;
use App\Models\SessionMembership;
use App\Models\User;
use Database\Seeders\SystemAccountHeadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankReferenceValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_bank_reference_on_form_sell_is_rejected_without_a_server_error(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $admin = User::factory()->admin()->create();
        $bank = User::factory()->bank()->create();
        $session = Session::factory()->current()->create([
            'name' => 'Current Season',
            'form_fee' => 100,
        ]);

        $payload = [
            'session_id' => $session->id,
            'buyer_name' => 'Amit Roy',
            'payment_mode' => 'bank',
            'bank_id' => $bank->id,
            'transaction_id' => 'QAB1-FS-1',
        ];

        $this->actingAs($admin)
            ->post(route('admin.admission.form-sell.store'), $payload)
            ->assertRedirect(route('admin.admission.form-sell'))
            ->assertSessionHas('success');

        $this->actingAs($admin)
            ->from(route('admin.admission.form-sell'))
            ->post(route('admin.admission.form-sell.store'), $payload)
            ->assertRedirect(route('admin.admission.form-sell'))
            ->assertSessionHasErrors('transaction_id');

        $this->assertSame(1, CashTransaction::query()->count());
        $this->assertEquals(100.0, $bank->freshBalance());
    }

    public function test_duplicate_bank_reference_on_admission_is_rejected_without_a_server_error(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $admin = User::factory()->admin()->create();
        $bank = User::factory()->bank()->create();
        $session = Session::factory()->current()->create([
            'form_fee' => 0,
            'from_date' => '2026-01-15',
            'to_date' => '2026-06-15',
            'extended_date' => '2026-09-15',
        ]);
        SessionAge::factory()->create(['session_id' => $session->id]);
        $batch = SessionBatch::factory()->create(['session_id' => $session->id]);
        $membership = SessionMembership::factory()->create([
            'session_id' => $session->id,
            'no_of_slot' => 1,
        ]);

        $firstCard = RfidCard::query()->create([
            'card_number' => 'RFID-A',
            'status' => RfidCard::STATUS_FREE,
        ]);
        $secondCard = RfidCard::query()->create([
            'card_number' => 'RFID-B',
            'status' => RfidCard::STATUS_FREE,
        ]);

        $payload = [
            'session_id' => $session->id,
            'session_membership_id' => $membership->id,
            'batch_ids' => [$batch->id],
            'full_name' => 'John Doe',
            'physically_disabled' => '0',
            'gender' => 'male',
            'date_of_birth' => now()->subYears(15)->toDateString(),
            'mobile_no' => '9876543210',
            'guardian_name' => 'Papa Doe',
            'relation' => 'father',
            'emergency_contact_no' => '9876543211',
            'address' => '123 Main Street',
            'police_station' => 'Main PS',
            'pin_code' => '700001',
            'is_extended_membership' => '0',
            'payment_mode' => 'bank',
            'bank_id' => $bank->id,
            'transaction_id' => 'QAB1-ADM-1',
        ];

        $this->actingAs($admin)
            ->post(route('admin.admission.store'), $payload + ['rfid_card_id' => $firstCard->id])
            ->assertRedirect();

        $this->actingAs($admin)
            ->from(route('admin.admission.current'))
            ->post(route('admin.admission.store'), $payload + [
                'rfid_card_id' => $secondCard->id,
                'full_name' => 'Jane Doe',
            ])
            ->assertRedirect(route('admin.admission.current'))
            ->assertSessionHasErrors('transaction_id');

        $this->assertSame(1, Admission::query()->count());
        $this->assertSame(1, CashTransaction::query()->count());
        $this->assertSame(RfidCard::STATUS_FREE, $secondCard->fresh()->status);
    }

    public function test_duplicate_bank_reference_on_upgrade_is_rejected_without_a_server_error(): void
    {
        $this->seed(SystemAccountHeadSeeder::class);

        $admin = User::factory()->admin()->create();
        $bank = User::factory()->bank()->create();
        $session = Session::factory()->current()->create([
            'form_fee' => 0,
            'from_date' => '2026-01-15',
            'to_date' => '2026-06-15',
            'extended_date' => '2026-09-15',
        ]);
        SessionAge::factory()->create(['session_id' => $session->id]);
        $batch = SessionBatch::factory()->create(['session_id' => $session->id]);
        $secondBatch = SessionBatch::factory()->create([
            'session_id' => $session->id,
            'start_time' => '07:00:00',
            'end_time' => '08:00:00',
        ]);
        $membership = SessionMembership::factory()->create([
            'session_id' => $session->id,
            'no_of_slot' => 1,
            'membership_cost' => 500,
        ]);
        $upgradeMembership = SessionMembership::factory()->create([
            'session_id' => $session->id,
            'no_of_slot' => 2,
            'membership_cost' => 1500,
        ]);
        $card = RfidCard::query()->create([
            'card_number' => 'RFID-UPG',
            'status' => RfidCard::STATUS_FREE,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.admission.store'), [
                'session_id' => $session->id,
                'session_membership_id' => $membership->id,
                'batch_ids' => [$batch->id],
                'full_name' => 'John Doe',
                'physically_disabled' => '0',
                'gender' => 'male',
                'date_of_birth' => now()->subYears(15)->toDateString(),
                'mobile_no' => '9876543210',
                'guardian_name' => 'Papa Doe',
                'relation' => 'father',
                'emergency_contact_no' => '9876543211',
                'address' => '123 Main Street',
                'police_station' => 'Main PS',
                'pin_code' => '700001',
                'rfid_card_id' => $card->id,
                'is_extended_membership' => '0',
                'payment_mode' => 'bank',
                'bank_id' => $bank->id,
                'transaction_id' => 'QAB1-UPG-1',
            ])
            ->assertRedirect();

        $admission = Admission::query()->first();
        $this->assertNotNull($admission);

        $this->actingAs($admin)
            ->from(route('admin.admission.show', $admission))
            ->post(route('admin.admission.upgrade', $admission), [
                'session_membership_id' => $upgradeMembership->id,
                'is_extended_membership' => '0',
                'batch_ids' => [$batch->id, $secondBatch->id],
                'payment_mode' => 'bank',
                'bank_id' => $bank->id,
                'transaction_id' => 'QAB1-UPG-1',
            ])
            ->assertRedirect(route('admin.admission.show', $admission))
            ->assertSessionHasErrors('transaction_id', errorBag: 'admissionUpgrade');

        $this->assertSame($membership->id, $admission->fresh()->session_membership_id);
        $this->assertSame(1, CashTransaction::query()->count());
    }
}
