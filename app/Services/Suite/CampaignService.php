<?php

namespace App\Services\Suite;

use App\Models\Company;
use App\Models\MarketingCampaign;
use App\Models\PosCustomer;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

final class CampaignService
{
    public function list(User $user): array
    {
        abort_unless($user->canDo('campaigns.view'), 403);

        $campaigns = MarketingCampaign::with('creator:id,name')->latest('id')->get();
        $customers = PosCustomer::orderBy('name')->get(['id', 'name', 'email', 'phone', 'loyalty_consent_at', 'loyalty_opted_out_at']);

        return [
            'campaigns' => $campaigns,
            'stats' => [
                'total_campaigns' => $campaigns->count(),
                'sent_campaigns' => $campaigns->where('status', 'sent')->count(),
                'total_messages_sent' => (int) $campaigns->sum('sent_count'),
                'reachable_customers' => $customers->count(),
            ],
            'segments' => [
                'all_customers' => $customers->count(),
                'loyalty_enrolled' => $customers->filter(fn ($c) => $c->loyalty_consent_at !== null && $c->loyalty_opted_out_at === null)->count(),
                'with_email' => $customers->filter(fn ($c) => ! empty($c->email))->count(),
                'with_phone' => $customers->filter(fn ($c) => ! empty($c->phone))->count(),
            ],
        ];
    }

    public function store(User $user, array $input): MarketingCampaign
    {
        abort_unless($user->canDo('campaigns.manage'), 403);

        $d = Validator::make($input, [
            'name' => 'required|string|max:180',
            'channel' => 'required|in:email,whatsapp,both',
            'audience' => 'required|in:all_customers,loyalty_enrolled,with_email,with_phone',
            'subject' => 'nullable|string|max:200',
            'message' => 'required|string|max:4000',
        ])->validate();

        $recipients = $this->resolveRecipients($d['audience']);

        $campaign = MarketingCampaign::create([
            'name' => trim($d['name']),
            'channel' => $d['channel'],
            'audience' => $d['audience'],
            'subject' => $d['subject'] ? trim($d['subject']) : trim($d['name']),
            'message' => trim($d['message']),
            'status' => 'draft',
            'recipients_count' => $recipients->count(),
            'sent_count' => 0,
            'created_by' => $user->id,
        ]);

        Audit::record('campaigns.created', (string) $campaign->id, ['name' => $campaign->name]);

        return $campaign;
    }

    public function dispatch(User $user, int $id): array
    {
        abort_unless($user->canDo('campaigns.manage'), 403);
        $campaign = MarketingCampaign::findOrFail($id);
        $company = Company::firstOrFail();

        $recipients = $this->resolveRecipients($campaign->audience);
        $emailsSent = 0;
        $whatsappLinks = [];

        foreach ($recipients as $customer) {
            $body = str_replace('{name}', $customer->name, $campaign->message);

            if (in_array($campaign->channel, ['email', 'both'], true) && ! empty($customer->email)) {
                Mail::raw($body."\n\n— {$company->name}", function ($msg) use ($customer, $campaign) {
                    $msg->to($customer->email)->subject($campaign->subject ?: $campaign->name);
                });
                $emailsSent++;
            }

            if (in_array($campaign->channel, ['whatsapp', 'both'], true) && ! empty($customer->phone)) {
                $cleanPhone = preg_replace('/[^0-9]/', '', $customer->phone);
                if ($cleanPhone !== '') {
                    $whatsappLinks[] = [
                        'customer_id' => $customer->id,
                        'name' => $customer->name,
                        'phone' => $customer->phone,
                        'url' => "https://wa.me/{$cleanPhone}?text=".rawurlencode($body),
                    ];
                }
            }
        }

        $campaign->update([
            'status' => 'sent',
            'recipients_count' => $recipients->count(),
            'sent_count' => max($emailsSent, count($whatsappLinks)),
            'sent_at' => now(),
        ]);

        Audit::record('campaigns.dispatched', (string) $campaign->id, ['emails_sent' => $emailsSent, 'whatsapp_links' => count($whatsappLinks)]);

        return [
            'campaign' => $campaign->fresh(),
            'emails_sent' => $emailsSent,
            'whatsapp_links' => $whatsappLinks,
            'message' => "Campaign dispatched: {$emailsSent} email(s) sent and ".count($whatsappLinks).' WhatsApp link(s) ready.',
        ];
    }

    public function delete(User $user, int $id): void
    {
        abort_unless($user->canDo('campaigns.manage'), 403);
        MarketingCampaign::findOrFail($id)->delete();
    }

    private function resolveRecipients(string $audience)
    {
        $query = PosCustomer::orderBy('name');

        return match ($audience) {
            'loyalty_enrolled' => $query->whereNotNull('loyalty_consent_at')->whereNull('loyalty_opted_out_at')->get(),
            'with_email' => $query->whereNotNull('email')->where('email', '!=', '')->get(),
            'with_phone' => $query->whereNotNull('phone')->where('phone', '!=', '')->get(),
            default => $query->get(),
        };
    }
}
