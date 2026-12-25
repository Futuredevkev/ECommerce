<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ core()->getCurrentLocale()->direction }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="robots" content="noindex" />
        <title>#{{ $meal->order->increment_id }}</title>

        <style>
            @page { margin: 4mm; }
            body { display: grid; justify-content: center; margin: 0; padding: 24px 12px; font: 14px/1.35 system-ui, sans-serif; color: #000; background: #e5e7eb; }
            main { box-sizing: border-box; width: 72mm; max-width: 100%; padding: 5mm 4mm; background: #fff; }
            header, .note { text-align: center; }
            h1 { margin: 0; font-size: 34px; line-height: 1.1; }
            p { margin: 2px 0; }
            ul { margin: 8px 0; padding: 8px 0; list-style: none; border-block: 1px dashed #000; }
            li + li { margin-top: 8px; }
            strong { font-size: 16px; }
            .note { padding: 6px; border: 2px solid #000; font-weight: 700; overflow-wrap: anywhere; }
            button { min-height: 44px; margin-top: 16px; font: inherit; cursor: pointer; }
            @media print {
                body { padding: 0; background: none; }
                main { padding: 0; }
                button { display: none; }
            }
        </style>
    </head>

    <body onload="window.print()">
        @php($slot = $meal->localSlot())

        <main>
            <header>
                <h1>{{ $slot->format('H:i') }}</h1>

                <p>{{ $slot->locale(app()->getLocale())->isoFormat('ddd D MMM') }} · @lang('food::app.'.$meal->mode)</p>

                <p>#{{ $meal->order->increment_id }} · {{ $meal->order->customer_full_name }}</p>
            </header>

            <ul>
                @foreach ($meal->order->items as $item)
                    <li>
                        <strong>{{ (int) $item->qty_ordered }} × {{ $item->name }}</strong>

                        @foreach (app(\Webkul\Food\Modifiers::class)->kitchenAttributes($item->additional ?? []) as $attribute)
                            <p>{{ $attribute['attribute_name'] }}: {{ is_array($attribute['option_label']) ? implode(', ', $attribute['option_label']) : $attribute['option_label'] }}</p>
                        @endforeach
                    </li>
                @endforeach
            </ul>

            @if ($meal->order->order_note)
                <p class="note">{!! nl2br(e($meal->order->order_note)) !!}</p>
            @endif
        </main>

        <button type="button" onclick="window.print()">@lang('food::app.print-ticket')</button>
    </body>
</html>
