<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\LeadNotificationMail;
use App\Support\PublicBrand;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Tests\TestCase;

final class ClientContentFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_environment_names_are_normalized_without_changing_the_legal_name(): void
    {
        $keys = ['SITE_NAME', 'SITE_SHORT_NAME', 'SITE_LEGAL_NAME', 'APP_NAME', 'MAIL_FROM_NAME', 'LEAD_NOTIFICATION_FROM_NAME'];
        $repository = Env::getRepository();
        $original = [];
        foreach ($keys as $key) {
            $original[$key] = $repository->get($key);
            $repository->set($key, 'Selective Wheels LLC');
        }
        try {
            foreach (['site', 'app', 'mail', 'lead'] as $file) {
                config([$file => require config_path($file.'.php')]);
            }
            foreach (['site.name', 'site.short_name', 'app.name', 'mail.from.name', 'lead.notification_from_name'] as $key) {
                $this->assertSame("Kenny's Friendly Services", config($key));
            }
            $this->assertSame('Selective Wheels LLC', config('site.legal_name'));
            $this->assertSame("Kenny's Friendly Services", Filament::getPanel('admin')->getBrandName());
            $mail = new LeadNotificationMail('contact', ['first_name' => 'Test']);
            $this->assertSame("Kenny's Friendly Services", $mail->envelope()->from->name);
            $this->assertStringNotContainsString('LLC', $mail->envelope()->subject);
            foreach (['/', '/about', '/our-team', '/warranty', '/guarantee', '/nationwide-delivery', '/contact', '/inventory', '/terms', '/privacy-policy'] as $path) {
                $this->get($path)->assertOk()->assertDontSee('Selective Wheels LLC')->assertInertia(fn ($page) => $page->where('site.name', "Kenny's Friendly Services")->missing('site.legal_name'));
            }
        } finally {
            foreach ($original as $key => $value) {
                $value === null ? $repository->clear($key) : $repository->set($key, $value);
            }
        }
        $this->assertSame('Another Dealership LLC', PublicBrand::name('Another Dealership LLC'));
    }

    public function test_eight_role_profiles_use_generated_portraits_and_preserve_owner_files(): void
    {
        $members = config('site.team');
        $this->assertCount(8, $members);
        $this->assertCount(8, array_unique(array_column($members, 'name')));
        $this->assertCount(8, array_unique(array_column($members, 'image')));

        foreach ($members as $member) {
            $this->assertMatchesRegularExpression('~^/images/kennys/team/[a-z-]+\.webp$~', $member['image']);
            $this->assertFileExists(public_path(ltrim($member['image'], '/')));
            $this->assertGreaterThan(0, getimagesize(public_path(ltrim($member['image'], '/')))[0]);
            $this->assertSame('Team portrait', $member['image_alt']);
            $this->assertNotContains($member['name'], ['Michael Bennett', 'Alex Orlov', 'Emily Parker']);
            $this->assertNotEmpty($member['biography']);
        }
        $this->get('/our-team')->assertOk()->assertInertia(fn ($page) => $page->has('site.team', 8)->missing('site.team_profiles_approved')->where('site.team.0.image', '/images/kennys/team/vehicle-sales.webp')->where('site.team.7.image', '/images/kennys/team/delivery-questions.webp'));
        $this->get('/about')->assertOk()->assertInertia(fn ($page) => $page->has('site.team', 8));
    }

    public function test_all_commercial_pages_share_the_exact_financing_copy_and_correct_address(): void
    {
        foreach (['/contact', '/warranty', '/guarantee', '/our-team'] as $path) {
            $this->get($path)->assertOk()->assertInertia(fn ($page) => $page
                ->where('site.financing_notice', config('site.financing_notice'))
                ->where('site.address', '191 Wellsville St, Bolivar, NY 14715, USA'));
        }
        $this->get('/finance')->assertGone();
        $this->post('/finance')->assertGone();
    }
}
