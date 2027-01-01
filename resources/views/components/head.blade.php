@props(['title', 'firm' => null])
@php($c = \App\Support\Brand::colors($firm->color ?? config('practicedesk.default_color')))
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="{{ $c['accent'] }}">
<title>{{ $title }} | {{ $firm->name ?? config('practicedesk.name') }}</title>
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<style>:root{--accent:{{ $c['accent'] }};--on-accent:{{ $c['on'] }};--accent-text:{{ $c['text'] }};--accent-soft:{{ $c['soft'] }};--accent-dark-text:{{ $c['dark_text'] }};--accent-dark-soft:{{ $c['dark_soft'] }}}</style>
<link rel="stylesheet" href="/css/app.css?v={{ filemtime(public_path('css/app.css')) }}">
