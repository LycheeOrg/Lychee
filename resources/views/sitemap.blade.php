{!! '<' . '?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"@if (array_any($entries, fn ($entry) => $entry->image !== null)) xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"@endif>
@foreach ($entries as $entry)
<url><loc>{{ $entry->loc }}</loc>@if ($entry->lastmod !== null)<lastmod>{{ $entry->lastmod }}</lastmod>@endif
@if ($entry->image !== null)<image:image><image:loc>{{ $entry->image }}</image:loc></image:image>@endif</url>
@endforeach
</urlset>
