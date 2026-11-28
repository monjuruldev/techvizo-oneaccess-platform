<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_settings')) {
            $keys = ['platform_name', 'organisation_name', 'mail_from_name', 'mail_header_logo_text',
                'mail_footer_text', 'wp_block_login_title', 'wp_block_login_message'];

            foreach (DB::table('system_settings')->whereIn('key', $keys)->where('is_encrypted', false)->get() as $setting) {
                $value = $this->updateBrand($setting->value);
                if ($value !== $setting->value) {
                    DB::table('system_settings')->where('key', $setting->key)
                        ->update(['value' => $value, 'updated_at' => now()]);
                    Cache::forget("shieldpass.setting.{$setting->key}");
                }
            }
        }

        if (Schema::hasTable('email_templates')) {
            $columns = ['name', 'description', 'subject', 'heading', 'body', 'cta_label', 'footer_note'];
            foreach (DB::table('email_templates')->where('is_system', true)->cursor() as $template) {
                $changes = [];
                foreach ($columns as $column) {
                    $value = $this->updateBrand($template->{$column});
                    if ($value !== $template->{$column}) {
                        $changes[$column] = $value;
                    }
                }

                if ($changes !== []) {
                    DB::table('email_templates')->where('id', $template->id)
                        ->update($changes + ['updated_at' => now()]);
                }
            }
        }
    }

    private function updateBrand(?string $value): ?string
    {
        return $value === null ? null : preg_replace('/(?<![\w@-])shieldpass(?![\w]|\.[a-z0-9])/i', 'ShieldPax', $value);
    }

    public function down(): void
    {
        // Branding values can be customized after the migration.
    }
};
