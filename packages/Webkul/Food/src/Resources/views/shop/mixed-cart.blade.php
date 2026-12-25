<p
    class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
    role="note"
    v-if="cart?.items?.some(item => item.type === 'dish') && cart.items.some(item => item.type !== 'dish')"
>
    @lang('food::app.mixed-cart')
</p>
