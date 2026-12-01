<?php

namespace Tests\Feature;

use App\Models\Bl;
use App\Models\BlCategory;
use App\Models\ChargeTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * BL categories with preset charges; charges typed on a BL are saved to
 * its category for next time.
 */
class ChargePresetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_manage_categories_and_their_preset_charges(): void
    {
        $token = $this->staffToken();

        $categoryId = $this->stream('admin/bl-categories', 'create', [], $token, ['name' => 'Steel', 'description' => 'Coils, billets'])
            ->assertOk()->json('category.id');

        $wharfage = $this->stream('admin/bl-categories', 'saveTemplate', [], $token, [
            'bl_category_id' => $categoryId, 'authority' => 'kpa', 'name' => 'Wharfage', 'amount' => 180000, 'currency' => 'KES',
        ])->assertOk()->assertJsonPath('template.source', 'preset')->json('template.id');

        // same name for the same payee in the same category is refused
        $this->stream('admin/bl-categories', 'saveTemplate', [], $token, [
            'bl_category_id' => $categoryId, 'authority' => 'kpa', 'name' => 'Wharfage', 'amount' => 1, 'currency' => 'KES',
        ])->assertUnprocessable()->assertJsonValidationErrors(['name']);

        $this->stream('admin/bl-categories', 'saveTemplate', [], $token, [
            'id' => $wharfage, 'authority' => 'kpa', 'name' => 'Wharfage', 'amount' => 185000, 'currency' => 'KES',
        ])->assertOk()->assertJsonPath('template.amount', '185000.00');

        $this->stream('admin/bl-categories', 'templates', [$categoryId], $token)->assertOk()->assertJsonCount(1, 'data.data');
        $this->stream('admin/bl-categories', 'list', [], $token)->assertOk()->assertJsonPath('data.data.0.charge_templates_count', 1);

        $this->stream('admin/bl-categories', 'list', [], $this->clientToken())->assertForbidden();
    }

    public function test_bl_charges_come_from_the_category_presets_and_custom_ones_are_saved_back(): void
    {
        $category = BlCategory::query()->create(['name' => 'Steel']);
        $preset = ChargeTemplate::query()->create(['bl_category_id' => $category->id, 'authority' => 'kpa', 'name' => 'Wharfage', 'amount' => 180000, 'currency' => 'KES']);
        $bl = Bl::factory()->create(['bl_category_id' => $category->id]);
        $token = $this->staffToken();

        $options = $this->stream('ops/clearance', 'summary', [$bl->id], $token)->json('options');
        $this->assertSame('Steel', $options['category']['name']);
        $this->assertSame(['Wharfage'], array_column($options['charge_templates'], 'name'));

        // a preset, with the amount changed for this BL only
        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $bl->id, 'charge_template_id' => $preset->id, 'authority' => 'kpa', 'description' => 'Wharfage',
            'amount' => 192500, 'currency' => 'KES', 'status' => 'assessed',
        ])->assertOk()->assertJsonPath('charge.charge_template_id', $preset->id)->assertJsonPath('charge.amount', '192500.00');
        $this->assertSame('180000.00', $preset->fresh()->amount);

        // a new charge typed on the BL joins the category's presets
        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $bl->id, 'authority' => 'cfs', 'description' => 'Scanning fee', 'amount' => 75, 'currency' => 'USD', 'status' => 'assessed',
        ])->assertOk();
        $custom = ChargeTemplate::query()->where('name', 'Scanning fee')->firstOrFail();
        $this->assertSame(['custom', $category->id, 'cfs', '75.00', 'USD'], [$custom->source, $custom->bl_category_id, $custom->authority, $custom->amount, $custom->currency]);

        // next BL in the category offers it
        $next = Bl::factory()->create(['bl_category_id' => $category->id]);
        $names = array_column($this->stream('ops/clearance', 'summary', [$next->id], $token)->json('options.charge_templates'), 'name');
        $this->assertSame(['Scanning fee', 'Wharfage'], $names);

        // typing an existing preset's name again doesn't change its default amount or duplicate it
        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $next->id, 'authority' => 'kpa', 'description' => 'Wharfage', 'amount' => 1, 'currency' => 'KES', 'status' => 'assessed',
        ])->assertOk()->assertJsonPath('charge.charge_template_id', $preset->id);
        $this->assertSame('180000.00', $preset->fresh()->amount);
        $this->assertSame(2, ChargeTemplate::query()->count());
    }

    public function test_presets_stay_within_their_category_and_bls_without_one_keep_free_text(): void
    {
        $steel = BlCategory::query()->create(['name' => 'Steel']);
        $foodPreset = ChargeTemplate::query()->create([
            'bl_category_id' => BlCategory::query()->create(['name' => 'Foodstuffs'])->id,
            'authority' => 'kpa', 'name' => 'Port Health fee', 'amount' => 5000, 'currency' => 'KES',
        ]);
        $steelBl = Bl::factory()->create(['bl_category_id' => $steel->id]);
        $plainBl = Bl::factory()->create();
        $token = $this->staffToken();

        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $steelBl->id, 'charge_template_id' => $foodPreset->id, 'authority' => 'kpa', 'description' => 'X', 'amount' => 1, 'currency' => 'KES', 'status' => 'assessed',
        ])->assertUnprocessable()->assertJsonValidationErrors(['charge_template_id']);

        $this->assertSame([], $this->stream('ops/clearance', 'summary', [$plainBl->id], $token)->json('options.charge_templates'));
        $this->stream('ops/clearance', 'saveCharge', [], $token, [
            'bl_id' => $plainBl->id, 'authority' => 'kpa', 'description' => 'One-off fee', 'amount' => 10, 'currency' => 'KES', 'status' => 'assessed',
        ])->assertOk()->assertJsonPath('charge.charge_template_id', null);
        $this->assertSame(1, ChargeTemplate::query()->count());
    }

    public function test_bl_form_takes_a_category(): void
    {
        $category = BlCategory::query()->create(['name' => 'Vehicles']);
        $bl = Bl::factory()->create();
        $token = $this->staffToken();

        $this->assertSame(['Vehicles'], array_column($this->stream('ops/bls', 'formOptions', [], $token)->json('categories'), 'name'));
        $this->stream('ops/bls', 'update', [], $token, [
            'id' => $bl->id, 'bl_number' => $bl->bl_number, 'client_id' => $bl->client_id, 'bl_category_id' => $category->id,
            'mode' => 'sea', 'clearance_route' => 'icd',
        ])->assertOk()->assertJsonPath('bl.bl_category_id', $category->id);
        $this->stream('ops/bls', 'get', [$bl->id], $token)->assertJsonPath('bl.category.name', 'Vehicles');
    }

    private function staffToken(): string
    {
        return User::factory()->create(['role' => User::ROLE_STAFF])->createToken('t')->plainTextToken;
    }

    private function clientToken(): string
    {
        return User::factory()->create(['role' => User::ROLE_CLIENT])->createToken('t')->plainTextToken;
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
