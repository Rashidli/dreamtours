<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\MessageRule;
use App\Models\MessageTemplate;
use App\Models\MessageTemplateVersion;
use App\Support\Messages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Message templates (every save is a new version) and the automatic reminder rules (CRM §14). */
class MessageTemplateController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:list-messages');
        $this->middleware('permission:edit-message-templates')->except(['index', 'preview']);
    }

    public function index(): View
    {
        return view('admin.messages.templates', [
            'templates' => MessageTemplate::with('updatedBy:id,name')->withCount('versions')->orderBy('name')->get(),
            'rules' => MessageRule::with('template')->orderBy('name')->get(),
            'logOnly' => config('mail.default') === 'log',
        ]);
    }

    public function edit(MessageTemplate $template): View
    {
        return view('admin.messages.template-form', [
            'template' => $template->load('versions.user:id,name'),
            'variables' => Messages::variablesFor($template->key),
            'sample' => $this->sampleBooking(),
        ]);
    }

    public function update(Request $request, MessageTemplate $template): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
        if ($unknown = Messages::unknownVariables($data['subject'].' '.$data['body'], $template->key)) {
            return back()->withInput()->withErrors(['body' => 'Unknown variable: {'.implode('}, {', $unknown).'}. Pick one from the list on the right.']);
        }
        DB::transaction(function () use ($template, $data, $request) {
            $textChanged = $template->subject !== $data['subject'] || $template->body !== $data['body'];
            $template->fill(['name' => $data['name'], 'subject' => $data['subject'], 'body' => $data['body'], 'is_active' => $request->boolean('is_active'), 'updated_by' => $request->user()->id]);
            if ($textChanged) {
                $template->version++;
                MessageTemplateVersion::create(['message_template_id' => $template->id, 'version' => $template->version, 'subject' => $data['subject'], 'body' => $data['body'], 'user_id' => $request->user()->id]);
            }
            $template->save();
        });

        return redirect()->route('message-templates.index')->with('message', '“'.$template->name.'” saved'.($template->wasChanged('version') ? ' as version '.$template->version : '').'.');
    }

    /** Live preview in the editor, filled with a real upcoming booking. */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate(['subject' => ['nullable', 'string', 'max:200'], 'body' => ['nullable', 'string', 'max:10000'], 'key' => ['nullable', 'string', 'max:60']]);
        $sample = $this->sampleBooking();
        $vars = $sample ? Messages::variables($sample) : array_combine(array_keys(Messages::VARIABLES), array_map(fn ($k) => '['.$k.']', array_keys(Messages::VARIABLES)));
        // Trip-day templates: an example stop.
        $vars += ['Stop Name' => 'Niagara Falls', 'Meeting Place' => 'Table Rock parking, bus bay 3', 'Return Time' => '3:30 PM', 'Old Time' => '3:00 PM', 'New Time' => '3:30 PM', 'Time Label' => 'the bus leaves', 'Stop Instructions' => 'Bring your ticket for the boat cruise.'];

        return response()->json([
            'subject' => Messages::render($data['subject'] ?? '', $vars),
            'body' => Messages::render($data['body'] ?? '', $vars),
            'unknown' => Messages::unknownVariables(($data['subject'] ?? '').' '.($data['body'] ?? ''), $data['key'] ?? null),
            'sample' => $sample ? $sample->reference : null,
        ]);
    }

    public function updateRule(Request $request, MessageRule $rule): RedirectResponse
    {
        $data = $request->validate([
            'message_template_id' => ['required', 'integer', 'exists:message_templates,id'],
            'days_before' => ['nullable', 'string', 'max:60', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'on_due_date' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ], ['days_before.regex' => 'Write the days as numbers separated by commas, e.g. 14, 7, 3, 1.']);
        $days = collect(explode(',', (string) ($data['days_before'] ?? '')))->map(fn ($d) => (int) trim($d))->filter(fn ($d) => $d >= 0 && $d <= 365)->unique()->sortDesc()->values()->all();
        $rule->update([
            'message_template_id' => $data['message_template_id'],
            'days_before' => $days,
            'on_due_date' => $request->boolean('on_due_date'),
            'is_active' => $request->boolean('is_active'),
            'updated_by' => $request->user()->id,
        ]);

        return back()->with('message', '“'.$rule->name.'” '.($rule->is_active ? 'is on' : 'is off').'.');
    }

    /** Run a rule now (e.g. after switching it on). Already-sent reminders are never sent again. */
    public function runRule(MessageRule $rule): RedirectResponse
    {
        abort_unless($rule->is_active, 422, 'Switch the rule on first.');
        $s = Messages::runRule($rule->load('template'));

        return back()->with('message', "{$rule->name}: {$s['queued']} queued, {$s['skipped']} skipped (not eligible or already sent today).");
    }

    private function sampleBooking(): ?Booking
    {
        return Booking::whereNotNull('tour_departure_id')->where('status', '!=', 'cancelled')
            ->whereHas('departure', fn ($q) => $q->where('departs_at', '>=', \App\Support\TripTime::now()))->latest('id')->first()
            ?? Booking::whereNotNull('tour_departure_id')->latest('id')->first();
    }
}
