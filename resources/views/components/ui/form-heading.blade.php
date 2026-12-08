@props(['number' => null, 'title' => null, 'description' => null])
<div data-form-heading {{ $attributes->class(['ui-form-heading flex items-center gap-3']) }}>
    @if ($number !== null)
        <div class="flex h-10 w-10 items-center justify-center text-sm font-semibold">{{ $number }}</div>
    @endif
    <div>
        @if ($title !== null)<h3 class="text-lg font-semibold text-slate-900">{{ $title }}</h3>@endif
        @if ($description !== null)<p class="text-sm text-slate-500">{{ $description }}</p>@endif
        {{ $slot }}
    </div>
    @isset($actions)<div class="ml-auto shrink-0">{{ $actions }}</div>@endisset
</div>
