{{-- A layout table for an email. Mail apps don't pass the font down to a table, so each one sets it. --}}
<table role="presentation" cellpadding="0" cellspacing="0" border="0" {{ $attributes->merge(['style' => 'font-family:Verdana,Arial,Geneva,sans-serif']) }}>{{ $slot }}</table>
