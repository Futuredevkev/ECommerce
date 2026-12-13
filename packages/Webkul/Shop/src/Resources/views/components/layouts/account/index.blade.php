<x-shop::layouts :has-feature="false" storefront-area="account">
    <!-- Page Title -->
    <x-slot:title>
        {{ $title ?? '' }}
    </x-slot>

    <!-- Page Content -->
    <div class="container px-15 max-lg:px-8 max-md:px-0">
        <x-shop::layouts.account.breadcrumb />

        <div class="storefront-page-start flex items-start gap-10 max-lg:gap-5 max-md:grid max-md:grid-cols-[minmax(0,1fr)] ltr:max-md:gap-0 rtl:max-md:gap-0 [&>.flex-auto]:min-w-0">
            {{ $slot }}
        </div>
    </div>
</x-shop::layouts>
