<?php

namespace App\Http\Controllers;

use App\Models\ContactInquiry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class PublicContactController
{
    public function store(Request $r)
    {
        // Basic honeypot against bots
        if (trim((string) $r->input('website', '')) !== '') {
            return response()->json(['message' => 'Thank you. Your message has been received.']);
        }

        $data = $r->validate([
            'name' => 'required|string|max:120',
            'company' => 'nullable|string|max:160',
            'email' => 'required|email|max:160',
            'phone' => 'nullable|string|max:40',
            'industry' => 'nullable|string|max:60',
            'topic' => 'nullable|in:sales,demo,support,enterprise,general',
            'message' => 'required|string|max:4000',
        ]);

        $recipients = config('services.betterlink.contact_recipients', [
            'sales@betterlinkone.com',
            'support@betterlinkone.com',
            'clemence@betterlinkone.com',
        ]);

        $inquiry = ContactInquiry::create([
            'name' => $data['name'],
            'company' => $data['company'] ?? null,
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'industry' => $data['industry'] ?? null,
            'topic' => $data['topic'] ?? 'sales',
            'message' => $data['message'],
            'ip_address' => $r->ip(),
            'recipients' => $recipients,
        ]);

        $subject = sprintf(
            '[Betterlink One Website] %s — %s%s',
            strtoupper($inquiry->topic),
            $inquiry->name,
            $inquiry->company ? " ({$inquiry->company})" : ''
        );

        $body = implode("\n", [
            'New Betterlink One Website Inquiry',
            '===================================',
            "Name:     {$inquiry->name}",
            'Company:  '.($inquiry->company ?: '—'),
            "Email:    {$inquiry->email}",
            'Phone:    '.($inquiry->phone ?: '—'),
            'Sector:   '.($inquiry->industry ?: '—'),
            "Topic:    {$inquiry->topic}",
            'Received: '.now()->format('Y-m-d H:i').' UTC',
            '',
            'Message:',
            $inquiry->message,
        ]);

        try {
            Mail::raw($body, function ($m) use ($recipients, $subject, $inquiry) {
                $m->to($recipients)
                    ->replyTo($inquiry->email, $inquiry->name)
                    ->subject($subject);
            });
            $inquiry->update(['emailed_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning('Public contact inquiry email dispatch failed', [
                'inquiry_id' => $inquiry->id,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'id' => $inquiry->id,
            'recipients' => $recipients,
            'message' => 'Thank you! Your message has been sent to our Betterlink One team. We will respond shortly.',
        ], 201);
    }
}
