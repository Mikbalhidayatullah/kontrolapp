@props(['headClass' => '', 'bodyClass' => ''])
<table {{ $attributes->class(['min-w-full divide-y divide-slate-200 text-sm']) }}>
    <thead class="bg-slate-950 text-left text-slate-200 {{ $headClass }}">{{ $head }}</thead>
    <tbody class="divide-y divide-slate-100 bg-white {{ $bodyClass }}">{{ $slot }}</tbody>
    @isset($footer)<tfoot>{{ $footer }}</tfoot>@endisset
</table>
