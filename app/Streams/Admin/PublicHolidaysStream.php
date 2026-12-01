<?php

namespace App\Streams\Admin;

use App\Models\PublicHoliday;
use App\Services\ChargeClock;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Settings › Core › Public holidays. Every change recalculates the charge
 * start dates of containers still at the port/ICD/CFS.
 */
#[Permission('settings')]
class PublicHolidaysStream extends Stream
{
    #[Permission('settings.public_holidays.list')]
    public function list(): Response
    {
        return PublicHoliday::query()
            ->select(['id', 'date', 'name', 'is_recurring', 'created_at'])
            ->tableResponse(['name']);
    }

    /** @return array{status: string, holiday: PublicHoliday, message: string} */
    #[Permission('settings.public_holidays.create')]
    public function create(): array
    {
        return $this->persist(new PublicHoliday);
    }

    /** @return array{status: string, holiday: PublicHoliday, message: string} */
    #[Permission('settings.public_holidays.update')]
    public function update(?int $id = null): array
    {
        return $this->persist(PublicHoliday::query()->findOrFail($id ?? request()->integer('id')));
    }

    /** @return array{status: string, message: string} */
    #[Permission('settings.public_holidays.delete')]
    public function destroy(?int $id = null): array
    {
        $holiday = PublicHoliday::query()->findOrFail($id ?? request()->integer('id'));
        $holiday->delete();
        $recalculated = $this->recalculate();
        ShRepository::storeLog('public_holiday_deleted', "Removed public holiday {$holiday->name}", $holiday);

        return ['status' => 'success', 'message' => "Holiday removed. {$recalculated} container(s) got new start dates."];
    }

    /** @return array{status: string, holiday: PublicHoliday, message: string} */
    private function persist(PublicHoliday $holiday): array
    {
        $data = Validator::validate(request()->all(), [
            'date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:255', Rule::unique('public_holidays', 'name')->where('date', request()->input('date'))->ignore($holiday->id)],
            'is_recurring' => ['boolean'],
        ], ['name.unique' => 'This holiday is already on that date.']);

        $holiday->fill($data)->save();
        $recalculated = $this->recalculate();
        $created = $holiday->wasRecentlyCreated;
        ShRepository::storeLog($created ? 'public_holiday_created' : 'public_holiday_updated', ($created ? 'Added' : 'Updated')." public holiday {$holiday->name}", $holiday);

        return [
            'status' => 'success',
            'holiday' => $holiday->fresh(),
            'message' => "Saved. {$recalculated} container(s) got new start dates.",
        ];
    }

    private function recalculate(): int
    {
        ChargeClock::forget();

        return ChargeClock::current()->recalculateOpen();
    }
}
