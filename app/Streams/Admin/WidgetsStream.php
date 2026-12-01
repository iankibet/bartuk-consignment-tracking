<?php

namespace App\Streams\Admin;

use App\Models\Core\Widget;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Demo stream that backs the sh-tailwind skill examples. Every code block in
 * the tables / forms / actions skills resolves to a method here and is
 * exercised by WidgetsStreamTest, so the examples cannot silently rot.
 */
#[Permission('widgets')]
class WidgetsStream extends Stream
{
    public ?Widget $widget = null;

    public function __construct(?int $widgetId = null)
    {
        if ($widgetId) {
            $this->widget = Widget::query()->findOrFail($widgetId);
        }
    }

    #[Permission('widgets.list')]
    public function list(): Response
    {
        return Widget::query()
            ->select(['id', 'name', 'price', 'active', 'created_at'])
            ->tableResponse(['name']);
    }

    /** @return array{status: string, widget: Widget} */
    #[Permission('widgets.create')]
    public function create(): array
    {
        return $this->persist(new Widget);
    }

    /** @return array{status: string, widget: Widget} */
    #[Permission('widgets.update')]
    public function update(): array
    {
        $widget = $this->widget ?? Widget::query()->findOrFail(request()->integer('id'));

        return $this->persist($widget);
    }

    /**
     * Row `url` actions in ShTable POST the row id in the body, so the id is
     * read from the request when the stream was not constructed with one.
     *
     * @return array{status: string, message: string}
     */
    #[Permission('widgets.delete')]
    public function destroy(?int $id = null): array
    {
        $id ??= request()->integer('id');
        $widget = $this->widget ?? Widget::query()->findOrFail($id);

        $widget->delete();
        ShRepository::storeLog('widget_deleted', "Deleted widget {$widget->name}", $widget);

        return ['status' => 'success', 'message' => 'Widget deleted'];
    }

    /** @return array{status: string, widget: Widget} */
    private function persist(Widget $widget): array
    {
        $data = Validator::validate(request()->all(), [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('widgets', 'name')->ignore($widget->id),
            ],
            'price' => ['nullable', 'numeric', 'min:0'],
            'active' => ['boolean'],
        ]);

        $widget->fill($data)->save();
        ShRepository::storeLog(
            $widget->wasRecentlyCreated ? 'widget_created' : 'widget_updated',
            ($widget->wasRecentlyCreated ? 'Created' : 'Updated')." widget {$widget->name}",
            $widget,
        );

        return ['status' => 'success', 'widget' => $widget->fresh()];
    }
}
