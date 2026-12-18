<?php

namespace Tests\Feature;

use App\Models\Admission;
use App\Models\RfidCard;
use App\Models\RfidCardHistory;
use App\Models\Session;
use App\Models\SessionAge;
use App\Models\SessionBatch;
use App\Models\SessionMembership;
use App\Models\User;
use Database\Seeders\SystemAccountHeadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RfidCardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $executive;

    private Session $session;

    private SessionAge $age;

    private SessionBatch $batch;

    private SessionMembership $membership;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SystemAccountHeadSeeder::class);

        $this->admin = User::factory()->admin()->create(['name' => 'Admin Actor']);
        $this->executive = User::factory()->executive()->create(['name' => 'Executive Actor']);

        $this->session = Session::factory()->current()->create([
            'name' => '2026 batch',
            'form_fee' => 100,
            'from_date' => '2026-01-15',
            'to_date' => '2026-06-15',
            'extended_date' => '2026-09-15',
        ]);
        $this->age = SessionAge::factory()->create([
            'session_id' => $this->session->id,
            'from_age' => 1,
            'to_age' => 150,
            'fee' => 3000,
        ]);
        $this->batch = SessionBatch::factory()->create([
            'session_id' => $this->session->id,
            'max_size' => 30,
        ]);
        $this->membership = SessionMembership::factory()->create([
            'session_id' => $this->session->id,
            'no_of_slot' => 1,
            'membership_cost' => 500,
        ]);
    }

    public function test_admin_can_register_a_card_from_the_reader_number(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.create'))
            ->assertOk()
            ->assertSee('Add RFID Card')
            ->assertSee('Tap a card');

        $this->actingAs($this->admin)
            ->post(route('admin.admission.rfid-cards.store'), ['card_number' => '  CARD-100  '])
            ->assertRedirect(route('admin.admission.rfid-cards.create'))
            ->assertSessionHas('success', 'Card registered.');

        $card = RfidCard::query()->where('card_number', 'CARD-100')->first();
        $this->assertNotNull($card);
        $this->assertSame(RfidCard::STATUS_FREE, $card->status);
        $this->assertNull($card->admission_id);

        $this->assertDatabaseHas('rfid_card_histories', [
            'rfid_card_id' => $card->id,
            'user_id' => $this->admin->id,
            'action' => RfidCardHistory::ACTION_REGISTERED,
        ]);
    }

    public function test_duplicate_card_number_is_rejected(): void
    {
        $this->registerCard('CARD-100');

        $this->actingAs($this->admin)
            ->from(route('admin.admission.rfid-cards.create'))
            ->post(route('admin.admission.rfid-cards.store'), ['card_number' => 'CARD-100'])
            ->assertRedirect(route('admin.admission.rfid-cards.create'))
            ->assertSessionHasErrors(['card_number' => 'This card is already registered.']);

        $this->assertSame(1, RfidCard::query()->count());
    }

    public function test_executive_cannot_add_a_card(): void
    {
        $this->actingAs($this->executive)
            ->get(route('admin.admission.rfid-cards.create'))
            ->assertForbidden();

        $this->actingAs($this->executive)
            ->post(route('admin.admission.rfid-cards.store'), ['card_number' => 'CARD-EXEC'])
            ->assertForbidden();

        $this->assertDatabaseMissing('rfid_cards', ['card_number' => 'CARD-EXEC']);
    }

    public function test_executive_add_routes_are_not_registered(): void
    {
        $this->actingAs($this->executive)
            ->get('/executive/admission/rfid-cards/create')
            ->assertNotFound();

        $this->actingAs($this->executive)
            ->post('/executive/admission/rfid-cards', ['card_number' => 'CARD-EXEC'])
            ->assertMethodNotAllowed();
    }

    public function test_both_roles_can_view_the_card_list(): void
    {
        $this->registerCard('CARD-100');

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index'))
            ->assertOk()
            ->assertSee('CARD-100')
            ->assertSee('Free')
            ->assertSee('Add Card')
            ->assertSee('>RFID Card</a>', false)
            ->assertSee('RFID Cards');

        $this->actingAs($this->executive)
            ->get(route('executive.admission.rfid-cards.index'))
            ->assertOk()
            ->assertSee('CARD-100')
            ->assertDontSee('Add Card')
            ->assertSee('>RFID Card</a>', false);
    }

    public function test_card_list_can_search_filter_and_paginate(): void
    {
        $admission = $this->makeAdmission('Asha Roy');
        $inUse = $this->assignCard($admission, 'CARD-INUSE');
        $this->registerCard('CARD-FREE');
        $lost = $this->registerCard('CARD-LOST');
        $lost->update(['status' => RfidCard::STATUS_LOST_OR_DAMAGED]);

        $otherSession = Session::factory()->over()->create(['name' => 'Old batch']);
        $otherAdmission = $this->makeAdmission('Old Member', $otherSession);
        $this->assignCard($otherAdmission, 'CARD-OLD');

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index', ['card_number' => 'INUSE']))
            ->assertOk()
            ->assertSee('CARD-INUSE')
            ->assertDontSee('CARD-FREE');

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index', ['status' => 'free']))
            ->assertOk()
            ->assertSee('CARD-FREE')
            ->assertDontSee('CARD-INUSE')
            ->assertDontSee('CARD-LOST');

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index', ['status' => 'lost_or_damaged']))
            ->assertOk()
            ->assertSee('CARD-LOST')
            ->assertDontSee('CARD-FREE');

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index', ['session_id' => $this->session->id]))
            ->assertOk()
            ->assertSee('CARD-INUSE')
            ->assertSee('2026 batch')
            ->assertSee('Asha Roy')
            ->assertDontSee('CARD-FREE')
            ->assertDontSee('CARD-LOST')
            ->assertDontSee('CARD-OLD');

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index', [
                'session_id' => $this->session->id,
                'status' => 'free',
            ]))
            ->assertOk()
            ->assertDontSee('CARD-INUSE')
            ->assertDontSee('CARD-FREE');

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index', ['session_id' => $otherSession->id]))
            ->assertOk()
            ->assertSee('CARD-OLD')
            ->assertDontSee('CARD-INUSE');

        for ($i = 1; $i <= 26; $i++) {
            $this->registerCard('PAGE-'.$i);
        }

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index'))
            ->assertOk()
            ->assertSee('page=2', false);

        $this->assertSame(RfidCard::STATUS_IN_USE, $inUse->fresh()->status);
    }

    public function test_in_use_row_links_to_the_admission(): void
    {
        $admission = $this->makeAdmission('Asha Roy');
        $this->assignCard($admission, 'CARD-INUSE');

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index'))
            ->assertOk()
            ->assertSee('In use')
            ->assertSee('2026 batch')
            ->assertSee(route('admin.admission.show', $admission), false)
            ->assertSee('Asha Roy');
    }

    public function test_lookup_reports_card_state(): void
    {
        $free = $this->registerCard('CARD-FREE');
        $lost = $this->registerCard('CARD-LOST');
        $lost->update(['status' => RfidCard::STATUS_LOST_OR_DAMAGED]);
        $admission = $this->makeAdmission('Asha Roy');
        $this->assignCard($admission, 'CARD-INUSE');

        $this->actingAs($this->executive)
            ->getJson(route('executive.admission.rfid-lookup', ['card_number' => 'CARD-FREE']))
            ->assertOk()
            ->assertJson([
                'id' => $free->id,
                'card_number' => 'CARD-FREE',
            ]);

        $this->actingAs($this->admin)
            ->getJson(route('admin.admission.rfid-lookup', ['card_number' => 'MISSING']))
            ->assertOk()
            ->assertJson(['error' => 'This card is not registered.']);

        $this->actingAs($this->admin)
            ->getJson(route('admin.admission.rfid-lookup', ['card_number' => 'CARD-LOST']))
            ->assertOk()
            ->assertJson(['error' => 'This card is lost or damaged.']);

        $this->actingAs($this->admin)
            ->getJson(route('admin.admission.rfid-lookup', ['card_number' => 'CARD-INUSE']))
            ->assertOk()
            ->assertJson(['error' => 'This card is already assigned to Asha Roy.']);
    }

    public function test_admission_create_requires_a_free_registered_card(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.admission.store'), $this->admissionPayload())
            ->assertSessionHasErrors(['rfid_card_id' => 'Tap a free card before submitting the admission.']);

        $lost = $this->registerCard('CARD-LOST');
        $lost->update(['status' => RfidCard::STATUS_LOST_OR_DAMAGED]);

        $this->actingAs($this->admin)
            ->post(route('admin.admission.store'), $this->admissionPayload([
                'rfid_card_id' => $lost->id,
            ]))
            ->assertSessionHasErrors(['rfid_card_id' => 'This card is lost or damaged.']);

        $holder = $this->makeAdmission('Asha Roy');
        $inUse = $this->assignCard($holder, 'CARD-INUSE');

        $this->actingAs($this->admin)
            ->post(route('admin.admission.store'), $this->admissionPayload([
                'rfid_card_id' => $inUse->id,
                'full_name' => 'Jane Doe',
            ]))
            ->assertSessionHasErrors(['rfid_card_id' => 'This card is already assigned to Asha Roy.']);

        $this->actingAs($this->admin)
            ->post(route('admin.admission.store'), $this->admissionPayload([
                'rfid_card_id' => 999999,
            ]))
            ->assertSessionHasErrors(['rfid_card_id' => 'Tap a registered card.']);

        $this->assertDatabaseMissing('admissions', ['full_name' => 'John Doe']);
        $this->assertDatabaseMissing('admissions', ['full_name' => 'Jane Doe']);
    }

    public function test_admission_create_assigns_the_card_and_writes_history(): void
    {
        $card = $this->registerCard('CARD-100');

        $this->actingAs($this->executive)
            ->post(route('executive.admission.store'), $this->admissionPayload([
                'rfid_card_id' => $card->id,
            ]))
            ->assertRedirect();

        $admission = Admission::query()->where('full_name', 'John Doe')->first();
        $this->assertNotNull($admission);
        $this->assertSame($card->id, $admission->rfid_card_id);

        $card->refresh();
        $this->assertSame(RfidCard::STATUS_IN_USE, $card->status);
        $this->assertSame($admission->id, $card->admission_id);

        $this->assertDatabaseHas('rfid_card_histories', [
            'rfid_card_id' => $card->id,
            'user_id' => $this->executive->id,
            'action' => RfidCardHistory::ACTION_ASSIGNED,
            'admission_id' => $admission->id,
            'person_name' => 'John Doe',
            'session_name' => '2026 batch',
        ]);
    }

    public function test_return_from_the_admission_list_frees_the_card(): void
    {
        $admission = $this->makeAdmission('Asha Roy');
        $card = $this->assignCard($admission, 'CARD-100');

        $this->actingAs($this->admin)
            ->post(route('admin.admission.card.release', $admission), ['status' => 'free'])
            ->assertRedirect(route('admin.admission.list', ['session_id' => $this->session->id]))
            ->assertSessionHas('success', 'Card updated.');

        $this->assertNull($admission->fresh()->rfid_card_id);
        $card->refresh();
        $this->assertSame(RfidCard::STATUS_FREE, $card->status);
        $this->assertNull($card->admission_id);

        $history = RfidCardHistory::query()
            ->where('rfid_card_id', $card->id)
            ->where('action', RfidCardHistory::ACTION_RETURNED)
            ->first();

        $this->assertNotNull($history);
        $this->assertSame($this->admin->id, $history->user_id);
        $this->assertSame($admission->id, $history->admission_id);
        $this->assertSame('Asha Roy', $history->person_name);
        $this->assertSame('2026 batch', $history->session_name);

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.history', $card))
            ->assertOk()
            ->assertSee('Returned')
            ->assertSee('Asha Roy')
            ->assertSee('2026 batch')
            ->assertSee('Admin Actor');
    }

    public function test_lost_or_damaged_release_and_mark_free(): void
    {
        $admission = $this->makeAdmission('Asha Roy');
        $card = $this->assignCard($admission, 'CARD-100');

        $this->actingAs($this->executive)
            ->post(route('executive.admission.card.release', $admission), ['status' => 'lost_or_damaged'])
            ->assertRedirect();

        $this->assertNull($admission->fresh()->rfid_card_id);
        $this->assertSame(RfidCard::STATUS_LOST_OR_DAMAGED, $card->fresh()->status);

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index'))
            ->assertOk()
            ->assertSee('Lost or damaged')
            ->assertSee('Mark free');

        $this->actingAs($this->executive)
            ->post(route('executive.admission.rfid-cards.mark-free', $card))
            ->assertRedirect(route('executive.admission.rfid-cards.index'));

        $this->assertSame(RfidCard::STATUS_FREE, $card->fresh()->status);
        $this->assertDatabaseHas('rfid_card_histories', [
            'rfid_card_id' => $card->id,
            'user_id' => $this->executive->id,
            'action' => RfidCardHistory::ACTION_RECOVERED,
        ]);
    }

    public function test_mark_free_is_rejected_unless_the_card_is_lost_or_damaged(): void
    {
        $card = $this->registerCard('CARD-FREE');

        $this->actingAs($this->admin)
            ->from(route('admin.admission.rfid-cards.index'))
            ->post(route('admin.admission.rfid-cards.mark-free', $card))
            ->assertRedirect(route('admin.admission.rfid-cards.index'))
            ->assertSessionHasErrors(['status' => 'Only a lost or damaged card can be marked free.']);

        $this->assertSame(RfidCard::STATUS_FREE, $card->fresh()->status);
    }

    public function test_card_can_be_assigned_again_after_return_on_a_current_session(): void
    {
        $admission = $this->makeAdmission('Asha Roy');
        $this->assignCard($admission, 'CARD-OLD');
        $newCard = $this->registerCard('CARD-NEW');

        $this->actingAs($this->admin)
            ->post(route('admin.admission.card.release', $admission), ['status' => 'free'])
            ->assertRedirect();

        $this->actingAs($this->executive)
            ->post(route('executive.admission.card.assign', $admission), ['card_number' => 'CARD-NEW'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Card assigned.');

        $this->assertSame($newCard->id, $admission->fresh()->rfid_card_id);
        $this->assertSame(RfidCard::STATUS_IN_USE, $newCard->fresh()->status);
        $this->assertSame($admission->id, $newCard->fresh()->admission_id);
    }

    public function test_over_session_can_release_a_card_but_cannot_assign_one(): void
    {
        $over = Session::factory()->over()->create(['name' => 'Old batch']);
        $admission = $this->makeAdmission('Old Member', $over);
        $card = $this->assignCard($admission, 'CARD-OLD');
        $free = $this->registerCard('CARD-FREE');

        $this->actingAs($this->admin)
            ->post(route('admin.admission.card.assign', $admission), ['card_number' => 'CARD-FREE'])
            ->assertSessionHasErrors(['card_number' => 'This admission already has a card.']);

        $this->actingAs($this->admin)
            ->post(route('admin.admission.card.release', $admission), ['status' => 'free'])
            ->assertRedirect();

        $this->assertNull($admission->fresh()->rfid_card_id);
        $this->assertSame(RfidCard::STATUS_FREE, $card->fresh()->status);

        $this->actingAs($this->executive)
            ->from(route('executive.admission.list', ['session_id' => $over->id]))
            ->post(route('executive.admission.card.assign', $admission), ['card_number' => 'CARD-FREE'])
            ->assertSessionHasErrors(['card_number' => 'A card can be assigned only for a current or upcoming session.']);

        $this->assertNull($admission->fresh()->rfid_card_id);
        $this->assertSame(RfidCard::STATUS_FREE, $free->fresh()->status);
    }

    public function test_assign_rejects_unusable_cards(): void
    {
        $admission = $this->makeAdmission('Asha Roy');
        $lost = $this->registerCard('CARD-LOST');
        $lost->update(['status' => RfidCard::STATUS_LOST_OR_DAMAGED]);
        $holder = $this->makeAdmission('Other Member');
        $this->assignCard($holder, 'CARD-INUSE');

        $this->actingAs($this->admin)
            ->post(route('admin.admission.card.assign', $admission), ['card_number' => 'MISSING'])
            ->assertSessionHasErrors(['card_number' => 'This card is not registered.']);

        $this->actingAs($this->admin)
            ->post(route('admin.admission.card.assign', $admission), ['card_number' => 'CARD-LOST'])
            ->assertSessionHasErrors(['card_number' => 'This card is lost or damaged.']);

        $this->actingAs($this->admin)
            ->post(route('admin.admission.card.assign', $admission), ['card_number' => 'CARD-INUSE'])
            ->assertSessionHasErrors(['card_number' => 'This card is already assigned to Other Member.']);

        $this->assertNull($admission->fresh()->rfid_card_id);
    }

    public function test_history_keeps_the_person_after_the_card_is_released(): void
    {
        $admission = $this->makeAdmission('Asha Roy');
        $card = $this->assignCard($admission, 'CARD-100');

        $this->actingAs($this->admin)
            ->post(route('admin.admission.card.release', $admission), ['status' => 'lost_or_damaged'])
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.history', $card))
            ->assertOk()
            ->assertSee('Lost or damaged')
            ->assertSee('Asha Roy')
            ->assertSee('2026 batch')
            ->assertSee('Admin Actor');

        $this->actingAs($this->admin)
            ->get(route('admin.admission.rfid-cards.index'))
            ->assertOk()
            ->assertDontSee('Asha Roy');
    }

    public function test_guest_and_bank_cannot_open_card_pages(): void
    {
        $this->get(route('admin.admission.rfid-cards.index'))
            ->assertRedirect(route('login'));

        $bank = User::factory()->bank()->create();

        $this->actingAs($bank)
            ->get(route('admin.admission.rfid-cards.index'))
            ->assertForbidden();
    }

    private function registerCard(string $number): RfidCard
    {
        return RfidCard::query()->create([
            'card_number' => $number,
            'status' => RfidCard::STATUS_FREE,
        ]);
    }

    private function assignCard(Admission $admission, string $number): RfidCard
    {
        $card = RfidCard::query()->create([
            'card_number' => $number,
            'status' => RfidCard::STATUS_IN_USE,
            'admission_id' => $admission->id,
        ]);

        $admission->update(['rfid_card_id' => $card->id]);

        return $card;
    }

    private function makeAdmission(string $name, ?Session $session = null): Admission
    {
        $session ??= $this->session;
        $age = $session->id === $this->session->id
            ? $this->age
            : SessionAge::factory()->create([
                'session_id' => $session->id,
                'from_age' => 1,
                'to_age' => 150,
                'fee' => 3000,
            ]);
        $membership = $session->id === $this->session->id
            ? $this->membership
            : SessionMembership::factory()->create([
                'session_id' => $session->id,
                'no_of_slot' => 1,
                'membership_cost' => 500,
            ]);

        return Admission::query()->create([
            'session_id' => $session->id,
            'session_start_date' => '2026-01-15',
            'session_end_date' => '2026-06-15',
            'is_extended_membership' => false,
            'session_membership_id' => $membership->id,
            'session_age_id' => $age->id,
            'full_name' => $name,
            'gender' => 'female',
            'date_of_birth' => now()->subYears(15)->toDateString(),
            'mobile_no' => '9876543210',
            'guardian_name' => 'Guardian',
            'relation' => 'father',
            'emergency_contact_no' => '9876543211',
            'address' => 'Address',
            'police_station' => 'PS',
            'pin_code' => '700001',
            'amount' => 3500,
            'payment_mode' => 'cash',
            'admitted_by' => $this->admin->id,
        ]);
    }

    private function admissionPayload(array $overrides = []): array
    {
        return array_merge([
            'session_id' => $this->session->id,
            'session_membership_id' => $this->membership->id,
            'batch_ids' => [$this->batch->id],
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
            'payment_mode' => 'cash',
        ], $overrides);
    }
}
