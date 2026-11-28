{{-- A message from the message centre: the stored text, paragraphs kept, links clickable. --}}
@extends('emails.layout')

@section('tone', 'info')
@section('title', $record->subject)
@section('preheader', \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', (string) $record->body), 110))
@section('body')
  @foreach(preg_split("/\n{2,}/", trim((string) $record->body)) as $paragraph)
    <p style="margin:0 0 14px;color:#4b5263;line-height:1.6;">{!! preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#b0034b;">$1</a>', nl2br(e($paragraph))) !!}</p>
  @endforeach
@endsection
