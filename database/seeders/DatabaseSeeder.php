<?php

namespace Database\Seeders;

use App\Enums\BlStatus;
use App\Enums\ContainerStatus;
use App\Models\Bl;
use App\Models\BlCategory;
use App\Models\ChargeTemplate;
use App\Models\Client;
use App\Models\Core\Department;
use App\Models\Core\DepartmentPermission;
use App\Models\DocumentType;
use App\Models\ShippingLine;
use App\Models\User;
use App\Models\Voyage;
use App\Services\ChargeClock;
use App\Support\ContainerNumber;
use Iankibet\Shbackend\App\Repositories\RoleRepository;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

/**
 * Local demo data: a Super Admin with every admin permission, one agent
 * staff member, two clients and a client login for each, shipping lines,
 * voyages and a few BLs at different stages.
 * Safe to re-run (everything is upserted by a natural key).
 *
 * Logins (local only, password "password"):
 *   admin@example.test   Super Admin (department: Super Administrators)
 *   staff@example.test   agent staff
 *   amina@example.test   client login for Mombasa Steel Importers
 *   brian@example.test   client login for Lakeside Foods
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // ── Admin department with every permission module ─────────────
        $department = Department::query()->updateOrCreate(
            ['name' => 'Super Administrators'],
            ['description' => 'Full access to every module'],
        );
        $this->grantAllPermissions($department);

        // ── Clients ───────────────────────────────────────────────────
        $steel = Client::query()->updateOrCreate(['name' => 'Mombasa Steel Importers'], [
            'kra_pin' => 'P051234567A', 'contact_name' => 'Amina Wanjiru', 'phone' => '+254711000001',
            'email' => 'imports@mombasasteel.example.test', 'address' => 'Changamwe, Mombasa',
            'report_emails' => ['imports@mombasasteel.example.test'], 'is_active' => true,
        ]);
        $foods = Client::query()->updateOrCreate(['name' => 'Lakeside Foods'], [
            'kra_pin' => 'P051234568B', 'contact_name' => 'Brian Otieno', 'phone' => '+254711000002',
            'email' => 'logistics@lakesidefoods.example.test', 'address' => 'Industrial Area, Kisumu',
            'report_emails' => ['logistics@lakesidefoods.example.test'], 'is_active' => true,
        ]);

        // ── Users ─────────────────────────────────────────────────────
        $users = [
            ['admin@example.test', 'Super Admin', '+254700000001', 'admin', $department->id, null],
            ['staff@example.test', 'Grace Mwende', '+254700000004', User::ROLE_STAFF, null, null],
            ['amina@example.test', 'Amina Wanjiru', '+254700000002', User::ROLE_CLIENT, null, $steel->id],
            ['brian@example.test', 'Brian Otieno', '+254700000003', User::ROLE_CLIENT, null, $foods->id],
        ];

        foreach ($users as [$email, $name, $phone, $role, $departmentId, $clientId]) {
            User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'phone' => $phone,
                'role' => $role,
                'department_id' => $departmentId,
                'client_id' => $clientId,
                'password' => 'password',
                'email_verified_at' => now(),
            ]);
        }

        $this->seedShipments($steel, $foods, User::query()->where('email', 'staff@example.test')->firstOrFail());
    }

    private function seedShipments(Client $steel, Client $foods, User $staff): void
    {
        $lines = collect([['Mediterranean Shipping Company', 'MSC', 4], ['Maersk', 'MAERSK', 5], ['CMA CGM', 'CMA', 4]])
            ->mapWithKeys(fn (array $l) => [$l[1] => ShippingLine::query()->updateOrCreate(['name' => $l[0]], ['code' => $l[1], 'default_free_days' => $l[2]])]);

        $daniela = Voyage::query()->updateOrCreate(['vessel_name' => 'MSC Daniela', 'voyage_number' => 'NX548R'], [
            'shipping_line_id' => $lines['MSC']->id, 'port_of_loading' => 'Shanghai',
            'eta' => now()->subDays(6)->toDateString(), 'ata' => now()->subDays(5)->toDateString(),
        ]);
        $kensington = Voyage::query()->updateOrCreate(['vessel_name' => 'Maersk Kensington', 'voyage_number' => '450S'], [
            'shipping_line_id' => $lines['MAERSK']->id, 'port_of_loading' => 'Jebel Ali',
            'eta' => now()->addDays(4)->toDateString(), 'ata' => null,
        ]);

        $bls = [
            ['MEDUKE5480012', $steel, $lines['MSC'], $daniela, 'icd', null, 'Hot-rolled steel coils', [BlStatus::EntryLodged, BlStatus::VesselExpected, BlStatus::Arrived, BlStatus::Discharged]],
            ['MEDUKE5480013', $foods, $lines['MSC'], $daniela, 'cfs', 'Bollore CFS', 'Packaged rice', [BlStatus::EntryLodged, BlStatus::VesselExpected, BlStatus::Arrived]],
            ['MAEU450S77812', $steel, $lines['MAERSK'], $kensington, 'direct', null, 'Steel billets', [BlStatus::EntryLodged, BlStatus::VesselExpected]],
        ];

        foreach ($bls as [$number, $client, $line, $voyage, $route, $cfs, $goods, $steps]) {
            $bl = Bl::query()->firstOrNew(['bl_number' => $number]);
            if ($bl->exists) {
                continue;
            }
            $bl->fill([
                'client_id' => $client->id, 'shipping_line_id' => $line->id, 'voyage_id' => $voyage->id,
                'clearance_route' => $route, 'cfs_name' => $cfs, 'consignee' => $client->name, 'goods_description' => $goods,
                'remarshalling_free_days' => $line->default_free_days, 'storage_free_days' => $line->default_free_days,
                'allocated_at' => now()->subDays(12)->toDateString(), 'created_by' => $staff->id,
            ])->save();
            $bl->statusEvents()->create(['field' => 'status', 'to_value' => $bl->status->value, 'occurred_at' => now()->subDays(12), 'recorded_by' => $staff->id, 'remarks' => 'BL added']);
            foreach ($steps as $i => $step) {
                $bl->changeStatus($step, now()->subDays(10 - 2 * $i), $staff);
            }
        }

        $this->seedContainers($staff);

        $this->seedCategories();
        $this->seedClearance($staff);
        $this->seedClearedBl($staff);
        // the daily report is off by default; on for one demo BL
        Bl::query()->where('bl_number', 'MEDUKE5390044')->update(['daily_report_enabled' => true]);

        // model events are off while seeding, so work out charge start dates here
        ChargeClock::forget();
        ChargeClock::current()->recalculateOpen();
    }

    /** BL categories with their usual charges; the demo BLs get one each. */
    private function seedCategories(): void
    {
        $presets = [
            'Steel' => [['kpa', 'Wharfage', 180000, 'KES'], ['kpa', 'Verification / handling', 42000, 'KES'], ['kebs', 'KEBS inspection fee', 15000, 'KES'], ['shipping_line', 'Delivery order fee', 150, 'USD']],
            'Foodstuffs' => [['kpa', 'Wharfage', 95000, 'KES'], ['port_health', 'Port Health inspection', 8500, 'KES'], ['shipping_line', 'Delivery order fee', 150, 'USD']],
            'Vehicles' => [['kpa', 'Ro-Ro wharfage', 60000, 'KES'], ['kra', 'Motor vehicle registration', 25000, 'KES']],
        ];
        foreach ($presets as $name => $charges) {
            $category = BlCategory::query()->firstOrCreate(['name' => $name]);
            foreach ($charges as [$authority, $charge, $amount, $currency]) {
                ChargeTemplate::query()->firstOrCreate(
                    ['bl_category_id' => $category->id, 'authority' => $authority, 'name' => $charge],
                    ['amount' => $amount, 'currency' => $currency],
                );
            }
        }

        $documents = [
            'Steel' => [['Bill of lading', true], ['Commercial invoice', true], ['Packing list', true], ['IDF', true], ['KEBS certificate of conformity', true], ['Mill test certificate', false]],
            'Foodstuffs' => [['Bill of lading', true], ['Commercial invoice', true], ['Packing list', true], ['IDF', true], ['Port Health certificate', true], ['Certificate of origin', false]],
            'Vehicles' => [['Bill of lading', true], ['Commercial invoice', true], ['Logbook / export certificate', true], ['Pre-shipment inspection', true]],
        ];
        foreach ($documents as $name => $types) {
            $category = BlCategory::query()->where('name', $name)->firstOrFail();
            foreach ($types as $i => [$type, $required]) {
                DocumentType::query()->firstOrCreate(['bl_category_id' => $category->id, 'name' => $type], ['is_required' => $required, 'sort' => $i]);
            }
        }

        foreach (['MEDUKE5480012' => 'Steel', 'MEDUKE5480013' => 'Foodstuffs', 'MAEU450S77812' => 'Steel'] as $number => $name) {
            Bl::query()->where('bl_number', $number)->whereNull('bl_category_id')
                ->update(['bl_category_id' => BlCategory::query()->where('name', $name)->value('id')]);
        }
    }

    /** Releases, KPA charges and an open hold on the demo BLs. */
    private function seedClearance(User $staff): void
    {
        $steel = Bl::query()->where('bl_number', 'MEDUKE5480012')->first();
        if ($steel && ! $steel->authorityReleases()->exists()) {
            $steel->authorityReleases()->create(['authority' => 'kra_customs', 'released_at' => now()->subDays(2)->toDateString(), 'reference' => 'RO-2026-11873', 'recorded_by' => $staff->id]);
            $steel->authorityReleases()->create(['authority' => 'kebs', 'recorded_by' => $staff->id]);
            $steel->charges()->create(['charge_template_id' => ChargeTemplate::query()->where('name', 'Wharfage')->where('bl_category_id', $steel->bl_category_id)->value('id'), 'authority' => 'kpa', 'description' => 'Wharfage', 'amount' => 186400, 'currency' => 'KES', 'status' => 'paid', 'paid_at' => now()->subDay()->toDateString(), 'receipt_number' => 'KPA-55120', 'recorded_by' => $staff->id]);
            $steel->charges()->create(['authority' => 'kpa', 'description' => 'Verification / handling', 'amount' => 42000, 'currency' => 'KES', 'status' => 'assessed', 'recorded_by' => $staff->id]);
            $steel->issues()->create(['kind' => 'hold', 'title' => 'KEBS inspection hold', 'details' => 'Samples taken from 2 coils for testing.', 'status' => 'open', 'raised_at' => now()->subDay()->setTime(11, 30), 'raised_by' => $staff->id]);
            $steel->refreshClearance($staff);
            $steel->documentRequests()->create([
                'document_type_id' => DocumentType::query()->where('bl_category_id', $steel->bl_category_id)->where('name', 'Packing list')->value('id'),
                'type_name' => 'Packing list', 'message' => 'Please send the packing list with coil numbers and weights.', 'requested_by' => $staff->id,
            ]);
        }

        $foods = Bl::query()->where('bl_number', 'MEDUKE5480013')->first();
        if ($foods && ! $foods->authorityReleases()->exists()) {
            $foods->authorityReleases()->create(['authority' => 'kra_customs', 'recorded_by' => $staff->id]);
            $foods->authorityReleases()->create(['authority' => 'port_health', 'recorded_by' => $staff->id]);
            $foods->refreshClearance($staff);
        }
    }

    /** A fully cleared BL, so the loading queue has something in it. */
    private function seedClearedBl(User $staff): void
    {
        if (Bl::query()->where('bl_number', 'MEDUKE5390044')->exists()) {
            return;
        }
        $client = Client::query()->where('name', 'Mombasa Steel Importers')->firstOrFail();
        $voyage = Voyage::query()->where('vessel_name', 'MSC Daniela')->firstOrFail();
        $bl = Bl::query()->create([
            'bl_number' => 'MEDUKE5390044', 'client_id' => $client->id, 'bl_category_id' => BlCategory::query()->where('name', 'Steel')->value('id'),
            'shipping_line_id' => $voyage->shipping_line_id, 'voyage_id' => $voyage->id, 'clearance_route' => 'icd',
            'consignee' => $client->name, 'goods_description' => 'Galvanised steel sheets',
            'remarshalling_free_days' => 4, 'storage_free_days' => 4, 'allocated_at' => now()->subDays(14)->toDateString(), 'created_by' => $staff->id,
        ]);
        foreach ([BlStatus::EntryLodged, BlStatus::VesselExpected, BlStatus::Arrived, BlStatus::Discharged, BlStatus::Released, BlStatus::KpaPaid] as $i => $step) {
            $bl->changeStatus($step, now()->subDays(12 - 2 * $i), $staff);
        }
        $bl->authorityReleases()->create(['authority' => 'kra_customs', 'released_at' => now()->subDays(3)->toDateString(), 'reference' => 'RO-2026-11702', 'recorded_by' => $staff->id]);
        $bl->authorityReleases()->create(['authority' => 'kebs', 'released_at' => now()->subDays(2)->toDateString(), 'reference' => 'COC-88120', 'recorded_by' => $staff->id]);
        $bl->charges()->create(['authority' => 'kpa', 'description' => 'Wharfage', 'amount' => 176000, 'currency' => 'KES', 'status' => 'paid', 'paid_at' => now()->subDay()->toDateString(), 'receipt_number' => 'KPA-55301', 'recorded_by' => $staff->id]);
        $bl->refreshClearance($staff);

        foreach ([['401300', 6, true], ['401301', 5, false], ['401302', 3, false]] as [$serial, $daysAgo, $ready]) {
            $base = 'MSCU'.$serial;
            $container = $bl->containers()->create(['container_number' => $base.ContainerNumber::checkDigit($base), 'size_type' => '40HC']);
            $container->changeStatus(ContainerStatus::Discharged, now()->subDays($daysAgo + 2)->setTime(9, 0), $staff);
            $container->changeStatus(ContainerStatus::RailedToIcd, now()->subDays($daysAgo + 1)->setTime(9, 0), $staff);
            $container->changeStatus(ContainerStatus::AtIcd, now()->subDays($daysAgo)->setTime(9, 0), $staff);
            if ($ready) {
                $container->changeStatus(ContainerStatus::ReadyToLoad, now()->subDay()->setTime(9, 0), $staff);
            }
        }
    }

    /** A few containers per BL, at stages that match the BL. */
    private function seedContainers(User $staff): void
    {
        $plan = [
            // BL => [[serial, size, [statuses with days ago]]...]
            'MEDUKE5480012' => [
                ['MSCU', '401220', '40HC', [[ContainerStatus::Discharged, 8], [ContainerStatus::RailedToIcd, 7], [ContainerStatus::AtIcd, 6]]],
                ['MSCU', '401221', '40HC', [[ContainerStatus::Discharged, 4], [ContainerStatus::RailedToIcd, 3], [ContainerStatus::AtIcd, 1]]],
                ['MSCU', '401222', '40HC', [[ContainerStatus::Discharged, 4]]],
                ['MEDU', '802310', '20GP', [[ContainerStatus::Discharged, 3]]],
            ],
            'MEDUKE5480013' => [
                ['MSCU', '553010', '20GP', [[ContainerStatus::Discharged, 3]]],
                ['MSCU', '553011', '20GP', []],
            ],
            'MAEU450S77812' => [
                ['MSKU', '907032', '40GP', []],
                ['MSKU', '907033', '40GP', []],
            ],
        ];

        foreach ($plan as $blNumber => $boxes) {
            $bl = Bl::query()->where('bl_number', $blNumber)->first();
            if (! $bl || $bl->containers()->exists()) {
                continue;
            }
            foreach ($boxes as [$owner, $serial, $size, $steps]) {
                $base = $owner.$serial;
                $container = $bl->containers()->create([
                    'container_number' => $base.ContainerNumber::checkDigit($base),
                    'size_type' => $size,
                ]);
                $container->statusEvents()->create(['field' => 'status', 'to_value' => 'on_vessel', 'occurred_at' => now()->subDays(12), 'recorded_by' => $staff->id, 'remarks' => 'Container added']);
                foreach ($steps as [$status, $daysAgo]) {
                    $container->changeStatus($status, now()->subDays($daysAgo)->setTime(10, 0), $staff);
                }
            }
        }
    }

    /** Give the department every admin permission of every module (as the Departments UI would). */
    private function grantAllPermissions(Department $department): void
    {
        $modules = collect(RoleRepository::getRolePermissions('admin', true))->reject(fn (string $m): bool => $m === 'common');

        foreach ($modules as $module) {
            $permissions = array_values(array_unique(RoleRepository::getModulePermissions('admin', $module)));
            if ($permissions === []) {
                continue;
            }

            $urls = (new RoleRepository)->extractRoleUrls($module, $permissions, 'admin');

            DepartmentPermission::query()->updateOrCreate(
                ['department_id' => $department->id, 'module' => $module],
                [
                    'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                    'urls' => json_encode(array_values(Arr::wrap($urls)), JSON_THROW_ON_ERROR),
                ],
            );
        }
    }
}
