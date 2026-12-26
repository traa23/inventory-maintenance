<?php

namespace Tests\Feature;

use App\Models\MasterBarang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class IndonesianValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->setLocale('id');
    }

    public function test_every_laravel_validation_message_has_an_indonesian_translation(): void
    {
        $english = Arr::dot(Arr::except(require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'), ['custom', 'attributes']));
        $indonesian = Arr::dot(require lang_path('id/validation.php'));

        $this->assertSame([], array_keys(array_diff_key($english, $indonesian)));

        foreach ($english as $key => $message) {
            preg_match_all('/:[a-z]+/', $message, $expected);
            preg_match_all('/:[a-z]+/', strtolower($indonesian[$key]), $actual);
            $this->assertEqualsCanonicalizing(array_unique($expected[0]), array_unique($actual[0]), $key);
        }
    }

    public function test_every_validated_field_has_an_indonesian_name(): void
    {
        $names = require lang_path('id/validation.php');
        $source = '';
        foreach (['InventoryController', 'InventoryPageController', 'Auth/AuthenticatedSessionController'] as $controller) {
            $source .= file_get_contents(app_path("Http/Controllers/{$controller}.php"));
        }
        preg_match_all("/'([a-z_.*]+)' => \[(?:'(?:required|nullable|sometimes|prohibited|image)\b|Rule::)/", $source, $fields);

        $this->assertNotEmpty($fields[1]);
        $this->assertSame([], array_values(array_diff(array_unique($fields[1]), array_keys($names['attributes']))));
    }

    public function test_forms_return_indonesian_messages(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'aktif' => true]);
        MasterBarang::create(['kode_barang' => 'BRG-1', 'nama_barang' => 'Valve', 'satuan' => 'unit']);

        $this->actingAs($admin)->from('/admin/barang')->post('/admin/barang', ['kode_barang' => 'BRG-1', 'min_stok' => -1])
            ->assertSessionHasErrors([
                'kode_barang' => 'Kode barang sudah digunakan.',
                'nama_barang' => 'Nama peralatan wajib diisi.',
                'satuan' => 'Satuan unit wajib diisi.',
                'min_stok' => 'Batas minimum stok minimal 0.',
            ]);

        $this->post('/admin/penukaran', ['status_awal' => 'repair', 'foto_before' => UploadedFile::fake()->image('besar.jpg')->size(6000)])
            ->assertSessionHasErrors([
                'pic_lapangan_id' => 'PIC lapangan wajib diisi.',
                'teknisi_id' => 'Teknisi penanggung jawab wajib diisi jika keputusan alur barang rusak adalah Repair.',
                'foto_before' => 'Ukuran foto before maksimal 5 MB.',
            ]);

        $this->put('/admin/profile/password', ['current_password' => 'x', 'password' => 'abc', 'password_confirmation' => 'abd'])
            ->assertSessionHasErrors(['password' => 'Kata sandi minimal 6 karakter.']);
    }

    public function test_photo_messages_and_error_summary_are_indonesian(): void
    {
        $big = UploadedFile::fake()->image('besar.jpg')->size(6000);
        $rules = ['foto_after' => ['array', 'max:3'], 'foto_after.*' => ['image', 'max:5120']];

        $this->assertSame('Ukuran setiap foto after maksimal 5 MB.', Validator::make(['foto_after' => [$big]], $rules)->errors()->first());
        $this->assertSame('Foto after maksimal 3 foto.', Validator::make(['foto_after' => array_fill(0, 4, UploadedFile::fake()->image('a.jpg'))], $rules)->errors()->first());

        $this->postJson('/login', [])->assertJsonPath('message', 'Alamat email wajib diisi. (dan 1 kesalahan lainnya)');
    }
}
