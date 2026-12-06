@component('mail::layout')
{{-- Header --}}
@slot('header')
@component('mail::header', ['url' => config('app.url')])
{{ $site_title }}
@endcomponent
@endslot

{{-- Body --}}
# {{ __('dialogs.login.magic_link_mail_subject', ['title' => $site_title]) }}

{{ __('dialogs.login.magic_link_mail_intro', ['title' => $site_title, 'username' => $username]) }}

@component('mail::button', ['url' => $url])
{{ __('dialogs.login.magic_link_mail_button') }}
@endcomponent

{{ __('dialogs.login.magic_link_mail_expiry', ['minutes' => $lifetime_minutes]) }}

{{ __('dialogs.login.magic_link_mail_ignore') }}

@component('mail::subcopy')
{{ __('dialogs.login.magic_link_mail_fallback') }} [{{ $url }}]({{ $url }})
@endcomponent

{{-- Footer --}}
@slot('footer')
@component('mail::footer')
<a href="{{ config('app.url') }}">{{ config('app.url') }}</a>
@endcomponent
@endslot
@endcomponent
