<x-mail::message>
@if (! empty($preheader))
<x-slot:preheader>{{ $preheader }}</x-slot:preheader>
@endif

{{-- Greeting --}}
@if (! empty($greeting))
# {{ $greeting }}
@else
@if ($level === 'error')
# @lang('Whoops!')
@else
# @lang('Hello!')
@endif
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Details: label / value rows (see EmailTemplates::mail) --}}
@if (! empty($details))
<table class="details" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($details as $label => $value)
<tr>
<td class="details-label{{ $loop->first ? '' : ' details-divider' }}">{{ $label }}</td>
<td class="details-value{{ $loop->first ? '' : ' details-divider' }}">{{ $value }}</td>
</tr>
@endforeach
</table>

@endif

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation --}}
@if (! empty($salutation))
{{ $salutation }}
@else
@lang('Regards,')<br>
{{ config('app.name') }}
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
@lang(
    "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\n".
    'into your web browser:',
    [
        'actionText' => $actionText,
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
