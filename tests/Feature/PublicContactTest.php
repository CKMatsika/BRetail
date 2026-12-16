<?php

namespace Tests\Feature;

use App\Models\ContactInquiry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PublicContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_contact_form_saves_inquiry_and_routes_to_all_three_emails(): void
    {
        Mail::fake();

        $this->get('/')->assertOk();
        $this->get('/sitemap.xml')->assertOk()->assertSee('<urlset', false);

        $res = $this->postJson('/contact', [
            'name' => 'Kudakwashe Banda',
            'company' => 'Zambezi Civil Works Pvt Ltd',
            'email' => 'kuda@zambezicivil.co.zw',
            'phone' => '+263771002003',
            'industry' => 'Construction & Civil Engineering',
            'topic' => 'demo',
            'message' => 'We would like a demo of Betterlink One Construction BOQ & IPCs for 4 sites.',
        ])->assertCreated()->json();

        $this->assertEquals([
            'sales@betterlinkone.com',
            'support@betterlinkone.com',
            'clemence@betterlinkone.com',
        ], $res['recipients']);

        $inquiry = ContactInquiry::findOrFail($res['id']);
        $this->assertEquals('Kudakwashe Banda', $inquiry->name);
        $this->assertEquals('demo', $inquiry->topic);
        $this->assertNotNull($inquiry->emailed_at);
    }
}
