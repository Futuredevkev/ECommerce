<?php

namespace Webkul\Food;

use Illuminate\Support\Collection;
use Webkul\DataTransfer\Helpers\Importers\Product\ExtraColumns;
use Webkul\Food\Repositories\DishScheduleRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;

class DishImportColumns implements ExtraColumns
{
    /**
     * The names of the groups of extras a dish offers, separated by a bar.
     */
    const EXTRAS = 'dish_extras';

    /**
     * The hours a dish is on the menu, such as 1-5=12:00-15:00,20:00-23:30|6=20:00-01:00.
     */
    const HOURS = 'dish_hours';

    /**
     * The value that empties what the dish had, as a blank cell leaves it alone.
     */
    const CLEAR = '-';

    /**
     * The groups of extras by lower-cased name, read once per import run.
     */
    protected ?Collection $groups = null;

    /**
     * Create the columns with the repositories they write to.
     */
    public function __construct(
        protected ModifierGroupRepository $modifierGroupRepository,
        protected DishScheduleRepository $dishScheduleRepository
    ) {}

    /**
     * The columns a dish can be imported with.
     */
    public function names(): array
    {
        return [self::EXTRAS, self::HOURS];
    }

    /**
     * What is wrong with the extras and hours of a row, if anything.
     */
    public function errors(array $row): array
    {
        $extras = $this->cell($row, self::EXTRAS);
        $hours = $this->cell($row, self::HOURS);
        $errors = [];

        if ($row['type'] !== 'dish') {
            return array_map(
                fn () => trans('food::app.import-dish-only'),
                array_filter([self::EXTRAS => $extras, self::HOURS => $hours], fn ($cell) => $cell !== null),
            );
        }

        if ($extras !== null && $error = $this->extrasError($extras)) {
            $errors[self::EXTRAS] = $error;
        }

        if ($hours !== null && $this->windows($hours) === null) {
            $errors[self::HOURS] = trans('food::app.import-hours');
        }

        return $errors;
    }

    /**
     * Assign the extras and store the hours of the dishes in a batch.
     */
    public function save(array $rows): void
    {
        foreach ($rows as $productId => $row) {
            if (($row['type'] ?? null) !== 'dish') {
                continue;
            }

            if (($extras = $this->cell($row, self::EXTRAS)) !== null) {
                $this->modifierGroupRepository->saveDishOptions($productId, ['groups' => $this->matches($extras)->flatten()->pluck('id')->all()]);
            }

            if (($hours = $this->cell($row, self::HOURS)) !== null) {
                $this->dishScheduleRepository->persist($productId, $this->windows($hours) ?? []);
            }
        }
    }

    /**
     * Why the named groups cannot be assigned: one is unknown or shares its name, or a size is missing.
     */
    protected function extrasError(string $extras): ?string
    {
        $matches = $this->matches($extras);

        if ($unknown = $matches->filter(fn (Collection $groups) => $groups->count() !== 1)->keys()->first()) {
            return trans('food::app.import-extras', ['name' => $unknown]);
        }

        return $this->modifierGroupRepository->missesBaseChoice($matches->flatten()->pluck('choices'))
            ? trans('food::app.invalid-size-rule')
            : null;
    }

    /**
     * The groups each written name matches, keyed by that name.
     */
    protected function matches(string $extras): Collection
    {
        $this->groups ??= $this->modifierGroupRepository->all(['id', 'name', 'choices'])->groupBy(fn ($group) => mb_strtolower(trim($group->name)));

        return collect($extras === self::CLEAR ? [] : explode('|', $extras))
            ->map(fn (string $name) => trim($name))
            ->filter()
            ->unique()
            ->mapWithKeys(fn (string $name) => [$name => $this->groups->get(mb_strtolower($name), collect())]);
    }

    /**
     * The weekly ranges written in a cell, or null when they cannot be read.
     */
    protected function windows(string $hours): ?array
    {
        $windows = [];

        foreach ($hours === self::CLEAR ? [] : explode('|', $hours) as $entry) {
            if (! preg_match('/^([1-7])(?:-([1-7]))?=([\d:,\- ]+)$/', trim($entry), $parts)) {
                return null;
            }

            $first = (int) $parts[1];
            $last = (int) ($parts[2] ?: $first);
            $days = range($first, $last);
            $ranges = array_map($this->range(...), explode(',', $parts[3]));

            if (
                in_array(null, $ranges, true)
                || count($ranges) > 2
                || $first > $last
                || array_intersect_key($windows, array_flip($days))
            ) {
                return null;
            }

            $windows += array_fill_keys($days, $ranges);
        }

        return $windows;
    }

    /**
     * An opening range such as 20:00-01:00, or null when it is not one.
     */
    protected function range(string $range): ?array
    {
        $time = '([01]\d|2[0-3]):([0-5]\d)';

        if (! preg_match("/^{$time}-{$time}$/", trim($range))) {
            return null;
        }

        [$opens, $closes] = explode('-', trim($range));

        return $opens === $closes ? null : compact('opens', 'closes');
    }

    /**
     * What a row holds in a column, or null when the cell is blank or the column is absent.
     */
    protected function cell(array $row, string $column): ?string
    {
        $value = trim((string) ($row[$column] ?? ''));

        return $value === '' ? null : $value;
    }
}
