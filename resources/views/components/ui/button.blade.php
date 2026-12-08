@props(['href' => null, 'type' => 'button'])
@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class(['inline-flex items-center justify-center rounded-2xl bg-slate-900 px-5 py-3 text-sm font-semibold text-white transition hover:bg-sky-700']) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class(['inline-flex items-center justify-center rounded-2xl bg-slate-900 px-5 py-3 text-sm font-semibold text-white transition hover:bg-sky-700']) }}>{{ $slot }}</button>
@endif
