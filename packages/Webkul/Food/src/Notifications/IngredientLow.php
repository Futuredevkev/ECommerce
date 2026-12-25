<?php

namespace Webkul\Food\Notifications;

use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Notification\Types\AbstractType;

class IngredientLow extends AbstractType
{
    /**
     * The icon class shown beside the notification.
     */
    protected string $icon = 'icon-product';

    /**
     * The colour of the icon.
     */
    protected string $tone = 'amber';

    /**
     * Keep the names, so the notification reads the same once the ingredient or the channel changes.
     */
    public function data(mixed $subject): array
    {
        $channel = core()->getAllChannels()->find($subject['channel_id']);

        return [
            'ingredient' => app(IngredientRepository::class)->find($subject['ingredient_id'])?->name,
            'channel' => $channel?->name ?: $channel?->code,
            'channel_code' => $channel?->code,
            'stock' => $subject['stock'],
        ];
    }

    /**
     * The ingredient that is running out.
     */
    public function title(array $data): string
    {
        return trans('food::app.ingredient-low', ['ingredient' => $data['ingredient'] ?? '']);
    }

    /**
     * What is left of it and where.
     */
    public function message(array $data): ?string
    {
        return trans('food::app.ingredient-left', ['stock' => $data['stock'] ?? 0, 'channel' => $data['channel'] ?? '']);
    }

    /**
     * The low stock list of the channel.
     */
    public function url(array $data): ?string
    {
        return route('admin.catalog.food_modifiers.index', ['stock' => 1, 'state' => 'low', 'channel' => $data['channel_code'] ?? null]);
    }
}
