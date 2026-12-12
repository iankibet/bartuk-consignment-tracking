<?php

namespace Tests\Feature;

use App\Models\Bl;
use App\Models\Container;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * CTS007: authority releases, KPA charges and issues/holds.
 */
class ClearanceStreamTest extends TestCase
{
    use RefreshDatabase;

    public function test_bl_is_released_once_every_required_authority_has_released(): void
    {
        $bl = Bl::factory()->create();
        $token = $this->staffToken();

        $this->stream('ops/clearance', 'setAuthorities', [], $token, ['bl_id' => $bl->id, 'authorities' => ['kra_customs', 'kebs']])->assertOk();
        $releases = $this->stream('ops/clearance', 'summary', [$bl->id], $token)->assertOk()->json('releases');
        $this->assertSame(['kra_customs', 'kebs'], array_column($releases, 'authority'));
        $this->assertSame('KRA Customs', $releases[0]['authority_label']);

        $this->stream('ops/clearance', 'recordRelease', [], $token, ['id' => $releases[0]['id'], 'released_at' => '2026-11-28', 'reference' => 'C-77'])->assertOk();
        $this->assertNull($bl->fresh()->released_at);

        $this->stream('ops/clearance', 'recordRelease', [], $token, ['id' => $releases[1]['id'], 'released_at' => '2026-11-30'])->assertOk();
        $this->assertSame('2026-11-30', $bl->fresh()->released_at->toDateString()); // the latest of the releases

        // dropping an authority keeps the others' data; adding one un-releases the BL until it releases too
        $this->stream('ops/clearance', 'setAuthorities', [], $token, ['bl_id' => $bl->id, 'authorities' => ['kra_customs', 'port_health']])->assertOk();
        $this->assertNull($bl->fresh()->released_at);
        $this->assertSame('C-77', $bl->authorityReleases()->where('authority', 'kra_customs')->value('reference'));

        // future dates are refused; clearing a date undoes a release
        $portHealth = $bl->authorityReleases()->where('authority', 'port_health')->firstOrFail();
        $this->stream('ops/clearance', 'recordRelease', [], $token, ['id' => $portHealth->id, 'released_at' => now()->addDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['released_at']);

        $fields = $bl->statusEvents()->pluck('field')->all();
        $this->assertContains('authority_release', $fields);
        $this->assertContains('released_at', $fields);
    }

    public function test_kpa_status_follows_the_charges(): void
    {
        $bl = Bl::factory()->create();
        $container = Container::factory()->for($bl)->create();
        $token = $this->staffToken();
        $this->assertSame('not_assessed', $bl->kpa_charges_status);

        $wharfage = $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $bl->id, 'authority' => 'kpa', 'description' => 'Wharfage', 'amount' => 125000, 'currency' => 'KES', 'status' => 'assessed',
        ])->assertOk()->json('charge.id');
        $this->assertSame('assessed', $bl->fresh()->kpa_charges_status);

        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $bl->id, 'authority' => 'kpa', 'description' => 'Storage', 'amount' => 300, 'currency' => 'USD',
            'container_id' => $container->id, 'status' => 'paid', 'paid_at' => '2026-11-30', 'receipt_number' => 'KPA-991',
        ])->assertOk();
        $this->assertSame('partially_paid', $bl->fresh()->kpa_charges_status);

        // paid needs a date
        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'id' => $wharfage, 'authority' => 'kpa', 'description' => 'Wharfage', 'amount' => 125000, 'currency' => 'KES', 'status' => 'paid',
        ])->assertUnprocessable()->assertJsonValidationErrors(['paid_at']);

        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'id' => $wharfage, 'authority' => 'kpa', 'description' => 'Wharfage', 'amount' => 125000, 'currency' => 'KES', 'status' => 'paid', 'paid_at' => '2026-12-01',
        ])->assertOk();
        $this->assertSame('paid', $bl->fresh()->kpa_charges_status);

        // shipping line charges don't change the KPA status
        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $bl->id, 'authority' => 'shipping_line', 'description' => 'Container deposit', 'amount' => 50000, 'currency' => 'KES', 'status' => 'assessed',
        ])->assertOk();
        $this->assertSame('paid', $bl->fresh()->kpa_charges_status);

        $summary = $this->stream('ops/clearance', 'summary', [$bl->id], $token)->json();
        $this->assertEquals(['assessed' => 125000, 'paid' => 125000], $summary['kpa_totals']['KES']);
        $this->assertEquals(['assessed' => 300, 'paid' => 300], $summary['kpa_totals']['USD']);

        $this->stream('ops/clearance', 'charges', [$bl->id], $token)->assertOk()
            ->assertJsonCount(3, 'data.data')
            ->assertJsonFragment(['container_number' => $container->container_number]);

        $this->stream('ops/clearance', 'deleteCharge', [], $token, ['id' => $wharfage])->assertOk();
        $this->assertSame('paid', $bl->fresh()->kpa_charges_status);
        $this->assertSame(['assessed', 'partially_paid', 'paid'], $bl->statusEvents()->where('field', 'kpa_charges_status')->reorder()->oldest('id')->pluck('to_value')->all());
    }

    public function test_charges_and_issues_only_name_containers_on_the_same_bl(): void
    {
        $bl = Bl::factory()->create();
        $elsewhere = Container::factory()->create();
        $token = $this->staffToken();

        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $bl->id, 'authority' => 'kpa', 'description' => 'X', 'amount' => 1, 'currency' => 'KES', 'status' => 'assessed', 'container_id' => $elsewhere->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['container_id']);

        $this->stream('ops/clearance', 'saveIssue', [], $token, [
            'bl_id' => $bl->id, 'kind' => 'hold', 'title' => 'X', 'container_id' => $elsewhere->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['container_id']);
    }

    public function test_staff_can_mark_a_charge_paid_without_editing_its_details(): void
    {
        $bl = Bl::factory()->create();
        $container = Container::factory()->for($bl)->create();
        $token = $this->staffToken();
        $id = $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $bl->id, 'container_id' => $container->id, 'authority' => 'kpa',
            'description' => 'Wharfage', 'amount' => 125000, 'currency' => 'KES', 'status' => 'assessed',
        ])->assertOk()->json('charge.id');

        $clientToken = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $bl->client_id])->createToken('t')->plainTextToken;
        $today = now()->toDateString();
        $this->stream('ops/clearance', 'markChargePaid', [], $clientToken, ['id' => $id, 'paid_at' => $today])->assertForbidden();
        $this->stream('ops/clearance', 'markChargePaid', [], $token, ['id' => $id])
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_at']);
        $this->stream('ops/clearance', 'markChargePaid', [], $token, ['id' => $id, 'paid_at' => now()->addDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors(['paid_at']);
        $this->assertSame('assessed', $bl->fresh()->kpa_charges_status);

        $this->stream('ops/clearance', 'markChargePaid', [], $token, [
            'id' => $id, 'paid_at' => $today, 'receipt_number' => 'KPA-991', 'amount' => 1,
        ])->assertOk()
            ->assertJsonPath('charge.status', 'paid')
            ->assertJsonPath('charge.amount', '125000.00')
            ->assertJsonPath('charge.container_id', $container->id)
            ->assertJsonPath('charge.paid_at', $today)
            ->assertJsonPath('charge.receipt_number', 'KPA-991');
        $this->assertSame('paid', $bl->fresh()->kpa_charges_status);

        $this->stream('ops/clearance', 'markChargePaid', [], $token, [
            'id' => $id, 'paid_at' => now()->subDay()->toDateString(), 'receipt_number' => 'KPA-992',
        ])->assertOk()->assertJsonPath('charge.paid_at', $today)->assertJsonPath('charge.receipt_number', 'KPA-991');
        $this->assertSame(1, $bl->statusEvents()->where('field', 'kpa_charges_status')->where('to_value', 'paid')->count());
    }

    public function test_issues_are_raised_resolved_and_reopened_with_history(): void
    {
        $bl = Bl::factory()->create();
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        $token = $staff->createToken('t')->plainTextToken;

        $id = $this->stream('ops/clearance', 'saveIssue', [], $token, [
            'bl_id' => $bl->id, 'kind' => 'hold', 'title' => 'KEBS inspection hold', 'details' => 'Sample taken for testing',
        ])->assertOk()->assertJsonPath('issue.status', 'open')->json('issue.id');

        $this->assertSame(1, $this->stream('ops/clearance', 'summary', [$bl->id], $token)->json('open_holds'));
        $this->stream('ops/clearance', 'issues', [$bl->id], $token, ['state' => 'open'])->assertOk()
            ->assertJsonPath('data.data.0.raised_by_name', $staff->name);

        $this->stream('ops/clearance', 'resolveIssue', [], $token, ['id' => $id])->assertUnprocessable()->assertJsonValidationErrors(['resolution']);
        $this->stream('ops/clearance', 'resolveIssue', [], $token, ['id' => $id, 'resolution' => 'Test passed, hold lifted'])
            ->assertOk()->assertJsonPath('issue.status', 'resolved')->assertJsonPath('issue.resolved_by', $staff->id);
        $this->assertSame(0, $this->stream('ops/clearance', 'summary', [$bl->id], $token)->json('open_holds'));
        $this->assertCount(0, $this->stream('ops/clearance', 'issues', [$bl->id], $token, ['state' => 'open'])->json('data.data'));

        $this->stream('ops/clearance', 'reopenIssue', [], $token, ['id' => $id])->assertOk();
        $this->assertSame(['issue_raised', 'issue_resolved', 'issue_reopened'], $bl->statusEvents()->reorder()->oldest('id')->pluck('field')->all());
    }

    public function test_clients_see_their_own_clearance_read_only(): void
    {
        $mine = Bl::factory()->create();
        $theirs = Bl::factory()->create();
        $token = User::factory()->create(['role' => User::ROLE_CLIENT, 'client_id' => $mine->client_id])->createToken('t')->plainTextToken;

        $this->stream('ops/clearance', 'summary', [$mine->id], $token)->assertOk();
        $this->stream('ops/clearance', 'charges', [$mine->id], $token)->assertOk();
        $this->stream('ops/clearance', 'issues', [$mine->id], $token)->assertOk();
        $this->stream('ops/clearance', 'summary', [$theirs->id], $token)->assertNotFound();
        $this->stream('ops/clearance', 'charges', [$theirs->id], $token)->assertNotFound();

        $this->stream('ops/clearance', 'setAuthorities', [], $token, ['bl_id' => $mine->id, 'authorities' => ['kebs']])->assertForbidden();
        $this->stream('ops/clearance', 'saveCharge', [], $token, ['bl_id' => $mine->id])->assertForbidden();
        $this->stream('ops/clearance', 'saveIssue', [], $token, ['bl_id' => $mine->id])->assertForbidden();

        // staff can't reach a BL through someone else's ids either: release rows are checked via their BL
        $other = Bl::factory()->create();
        $staffToken = $this->staffToken();
        $this->stream('ops/clearance', 'setAuthorities', [], $staffToken, ['bl_id' => $other->id, 'authorities' => ['kebs']])->assertOk();
        $release = $other->authorityReleases()->firstOrFail();
        $this->stream('ops/clearance', 'recordRelease', [], $token, ['id' => $release->id, 'released_at' => '2026-11-30'])->assertForbidden();
    }

    private function staffToken(): string
    {
        return User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;
    }

    /**
     * @param  array<int, mixed>  $params
     * @param  array<string, mixed>  $data
     */
    private function stream(string $stream, string $action, array $params, ?string $token, array $data = []): TestResponse
    {
        Auth::forgetGuards();

        return $this->postJson('/api/streamline', [
            'stream' => $stream, 'action' => $action, 'params' => $params, ...$data,
        ], $token ? ['Authorization' => 'Bearer '.$token] : []);
    }
}
