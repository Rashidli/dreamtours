{{-- A message from the message centre: the stored text, laid out as designed blocks (App\Support\EmailBody). --}}
@extends('emails.layout')
@php($parsed = \App\Support\EmailBody::parse((string) $record->body))
@php($pill = $record->template?->name ?? $record->booking?->tour?->name)

@section('tone', 'info')
@if($pill)@section('status', preg_replace('/\s*\(.*\)$/', '', $pill))@endif
@section('title', $record->subject)
@section('preheader', \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', (string) $record->body), 110))
@if($parsed['footer'])
  @section('footer_note')
    {!! collect(explode("\n", $parsed['footer']))->map(fn ($l) => preg_match('~^Unsubscribe:\s*(https?://\S+)~i', $l, $u) ? '<a href="'.e($u[1]).'" style="color:#ffffff;font-weight:600;">Unsubscribe</a>' : e($l))->implode('<br>') !!}
  @endsection
@endif
@section('body')
  @include('emails.partials.blocks', ['blocks' => $parsed['blocks']])
@endsection
