<?php

namespace Tests\Unit;

use App\Support\EmailBody;
use PHPUnit\Framework\TestCase;

/** Template text → designed email blocks (greeting, details card, button, list, sign-off, campaign footer). */
class EmailBodyTest extends TestCase
{
    public function test_a_trip_reminder_becomes_greeting_card_button_and_signoff(): void
    {
        $text = "Hello Ana,\n\nA reminder that Niagara departs at 7:00 AM.\n\nPickup: Square One\nSeats: 12, 13\nYour tour leader: \n\nYour trip page (times, pickup, seats — always up to date): https://x.test/trip/1?v=1\n\nThank you,\nDreamTour\n416-555-0101";
        $b = EmailBody::parse($text)['blocks'];
        $this->assertSame(['greeting', 'p', 'rows', 'button', 'signoff'], array_column($b, 'type'));
        $this->assertSame([['Pickup', 'Square One'], ['Seats', '12, 13']], $b[2]['rows'], 'an empty value is left out');
        $this->assertSame(['Open your trip page', 'https://x.test/trip/1?v=1', 'times, pickup, seats — always up to date'], [$b[3]['label'], $b[3]['url'], $b[3]['note']]);
    }

    public function test_lists_mixed_paragraphs_and_the_campaign_footer(): void
    {
        $parsed = EmailBody::parse("Hi Bo,\n\n- One\n- Two\n\nYour remaining balance is CA\$100.\nBooking: DT-1\nTotal: CA\$200\n\n—\nYou are receiving this because…\nUnsubscribe: https://x.test/u/1");
        $this->assertSame(['greeting', 'list', 'p', 'rows'], array_column($parsed['blocks'], 'type'));
        $this->assertStringContainsString('Unsubscribe: https://x.test/u/1', $parsed['footer']);
        $this->assertSame(['greeting', 'p', 'signoff'], array_column(EmailBody::parse("Hello Ana,\n\nThank you — we received your request.\n\nKind regards,\nDreamTour")['blocks'], 'type'), 'a sentence starting with "Thank you" is not the sign-off');
        $this->assertSame('a <strong style="color:#0b1120;">b</strong> &lt;i&gt;', EmailBody::inline('a **b** <i>'));
    }
}
