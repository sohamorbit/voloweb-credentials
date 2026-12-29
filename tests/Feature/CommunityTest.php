<?php

namespace Tests\Feature;

use App\Models\User;
use App\Offers\OfferData;
use App\Offers\OfferPdf;
use App\Support\Portal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommunityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    private function loginAs(string $role = 'Super Admin'): void
    {
        $user = User::forceCreate([
            'name' => 'QA Admin',
            'role_id' => DB::table('roles')->where('name', $role)->value('id'),
            'email' => 'admin@example.test',
            'active' => true,
            'password' => bin2hex(random_bytes(22)),
        ])->fresh();
        $this->actingAs($user)->withSession(['epoch' => $user->epoch]);
    }

    private function fields(array $overrides = []): array
    {
        return array_replace(Portal::defaults(), [
            'organization' => 'Canopy Academy',
            'address' => 'Test campus',
            'support' => 'office@example.test',
            'website' => 'https://example.test',
            'accent' => '#03675b',
            'portal_title' => 'Find a certificate',
            'portal_layout' => 'centered',
            'theme_mode' => 'dark',
            'portal_intro' => 'Search with a unique ID',
            'portal_footer' => 'Canopy registrar',
            'portal_about' => 'Accreditation team',
            'portal_privacy' => 'Contact the registrar',
        ], $overrides);
    }

    public function test_loading_a_brand_asset_preserves_the_previous_form(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/brand/favicon')->assertOk();
        $this->assertSame(url('/login'), session()->previousUrl());
    }

    public function test_community_has_no_hosted_setup_routes(): void
    {
        $this->get('/activate')->assertNotFound();
        $this->get('/install.php')->assertNotFound();
    }

    public function test_communication_pages_and_validation(): void
    {
        $this->loginAs();
        $this->get('/admin/communication')->assertForbidden();
        $this->post('/admin/modules/communication/add')->assertSessionHasNoErrors();
        $this->get('/admin/communication')->assertOk()->assertSee('Communication Center');
        $this->get('/admin/communication/compose')->assertOk()->assertSee('Compose email');
        $this->post('/admin/communication/compose', [])->assertSessionHasErrors(['nonce', 'action', 'category']);
        $this->assertDatabaseCount('com_messages', 0);
        $this->get('/admin/communication/history?state=Draft')->assertOk()->assertSee('Drafts');
        $this->get('/admin/communication/settings/templates')->assertOk();
    }

    public function test_new_credential_wizard_opens_without_sample_data(): void
    {
        $this->loginAs();
        $this->get('/admin/credentials/new')
            ->assertOk()
            ->assertSee('Recipient information')
            ->assertSee('Add project')
            ->assertDontSee('Optional suggestions for review');
        $this->assertDatabaseCount('credentials', 0);
    }

    public function test_empty_org(): void
    {
        foreach ([
            'users',
            'recipients',
            'credentials',
            'authorized_signatures',
            'hr_people',
            'hr_offers',
            'hr_documents',
        ] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        self::assertNull(Portal::settings()['signature_id']);
        self::assertTrue(Portal::settings()['surname']);
        self::assertFalse(Portal::settings()['downloads']);
        $this->get('/')->assertOk()->assertSee('Verify your credentials')->assertSee('layout-illustrated')->assertSee('Organization');
    }

    public function test_brand_and_homepage(): void
    {
        $this->loginAs();
        $this->get('/admin/settings')->assertOk()->assertSee('Brand and homepage');
        $post = $this->fields([
            'logo' => UploadedFile::fake()->image('day.jpg', 350, 90),
            'dark_logo' => UploadedFile::fake()->image('night.png', 300, 100),
            'favicon' => UploadedFile::fake()->image('mark.png', 128, 128),
        ]);
        $this->post('/admin/settings', $post)->assertSessionHasNoErrors()->assertRedirect('/admin/settings');
        $this->get('/')->assertOk()->assertSee('Canopy Academy')->assertSee('Canopy registrar')->assertSee('Find a certificate')->assertSee('layout-centered')->assertSee('data-color-mode="dark"', false)->assertSee('#03675b');
        $this->get('/about')->assertOk()->assertSee('Accreditation team');
        $this->get('/privacy')->assertOk()->assertSee('Contact the registrar');
        $first = Portal::settings();
        foreach (['logo', 'dark_logo', 'favicon'] as $key) {
            Storage::disk('local')->assertExists($first[$key]);
            $this->get('/brand/'.$key)->assertOk()->assertHeader('Content-Type', 'image/png');
        }
        $this->get('/brand/signature_id')->assertNotFound();
        $this->get('/brand/hero_image')->assertNotFound();
        $this->post('/admin/settings', $this->fields([
            'portal_layout' => 'illustrated',
            'hero_image' => UploadedFile::fake()->image('campus.png', 740, 550),
        ]))->assertSessionHasNoErrors();
        $this->get('/')->assertOk()->assertSee('brand/hero_image');
        $this->get('/brand/hero_image')->assertOk();
        $this->post('/admin/settings', $this->fields(['remove_hero_image' => 1]))->assertSessionHasNoErrors();
        $this->get('/brand/hero_image')->assertNotFound();
        $this->get('/')->assertDontSee('brand/hero_image');
        $this->post('/admin/settings', $this->fields(['remove_dark_logo' => 1]))->assertSessionHasNoErrors();
        $this->assertNull(Portal::settings()['dark_logo']);
        $this->assertSame($first['logo'], Portal::settings()['logo']);
        Storage::disk('local')->assertExists($first['dark_logo']);
    }

    public function test_only_admin_can_rebrand(): void
    {
        $this->get('/admin/settings')->assertRedirect();
        $this->loginAs('HR Manager');
        $this->post('/admin/settings', $this->fields())->assertForbidden();
        self::assertSame('Organization', Portal::settings()['organization']);
    }

    public function test_unsafe_upload_or_layout_cannot_replace_brand(): void
    {
        $this->loginAs();
        $this->post('/admin/settings', $this->fields([
            'portal_layout' => 'unknown',
            'theme_mode' => 'other',
            'accent' => 'red',
            'logo' => UploadedFile::fake()->createWithContent('file.svg', '<svg></svg>'),
        ]))->assertSessionHasErrors(['portal_layout', 'theme_mode', 'accent', 'logo']);
        $this->post('/admin/settings', $this->fields(['portal_title' => 'Example <b>heading</b>']))->assertSessionHasNoErrors();
        $this->get('/')->assertSee('Example &lt;b&gt;heading&lt;/b&gt;', false)->assertDontSee('Example <b>heading</b>', false);
    }

    public function test_missing_signature_blocks_approval(): void
    {
        $this->expectException(ValidationException::class);
        OfferData::signature();
    }

    public function test_organization_signer_and_document(): void
    {
        $this->loginAs();
        $file = new UploadedFile(public_path('mark.png'), 'test-shape.png', 'image/png', null, true);
        $signer = DB::table('authorized_signatures')->insertGetId([
            'name' => 'Test Officer',
            'designation' => 'Program Director',
            'categories' => json_encode([DB::table('credential_types')->where('code', 'OFF')->value('id')]),
            'active' => true,
            'image' => Portal::image($file),
        ]);
        $this->post('/admin/settings', $this->fields(['signature_id' => $signer]))->assertSessionHasNoErrors();
        $sign = OfferData::signature();
        self::assertSame('Test Officer', $sign->name);
        $doc = OfferData::capture((object) ['name' => 'Test Applicant', 'kind' => 'Intern'], [
            'email' => 'student@example.test',
            'designation' => 'Intern',
            'unit' => 'Training',
            'manager' => 'Test Manager',
            'start' => today()->toDateString(),
            'end' => today()->addMonths(2)->toDateString(),
        ], [
            'day' => today()->toDateString(),
            'deadline' => today()->addDays(5)->toDateString(),
            'orientation' => 'portrait',
            'contact' => 'office@example.test',
            'arrangement' => 'Remote',
            'compensation' => 'Test compensation',
            'body' => 'Test document.',
        ], 'TEST-001', 1);
        self::assertSame('Program Director', $doc['org']['position']);
        [$pdf,$box] = (new OfferPdf($doc, $sign))->render();
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertNotEmpty($box);
        DB::table('authorized_signatures')->where('id', $signer)->update(['categories' => '[]']);
        $this->expectException(ValidationException::class);
        OfferData::signature();
    }
}
