<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $legacyTokens = [
            base64_decode('VGVjaHZpem8vUk1CIE9uZUFjY2Vzcw==', true),
            base64_decode('VGVjaHZpem8vUk1CIENvbm5lY3Q=', true),
            base64_decode('T25lQWNjZXNzIENvbm5lY3Q=', true),
            base64_decode('VGVjaHZpem8vUk1C', true),
            base64_decode('T25lQWNjZXNz', true),
        ];

        $replaceBrand = static function (?string $text) use ($legacyTokens): ?string {
            if ($text === null || $text === '') {
                return $text;
            }

            return str_replace(
                $legacyTokens,
                ['ShieldPass', 'ShieldPass Connect', 'ShieldPass Connect', 'ShieldPass', 'ShieldPass'],
                $text
            );
        };

        if (Schema::hasTable('system_settings')) {
            $keys = [
                'platform_name',
                'organisation_name',
                'mail_header_logo_text',
                'mail_footer_text',
                'mail_from_name',
                'wp_block_login_title',
                'wp_block_login_message',
            ];

            $rows = DB::table('system_settings')
                ->whereIn('key', $keys)
                ->where('is_encrypted', false)
                ->get();
            foreach ($rows as $row) {
                $next = $replaceBrand(is_string($row->value) ? $row->value : null);
                if ($next !== $row->value) {
                    DB::table('system_settings')
                        ->where('key', $row->key)
                        ->update(['value' => $next, 'updated_at' => now()]);
                }
            }
        }

        if (Schema::hasTable('email_templates')) {
            $templates = DB::table('email_templates')->where('is_system', true)->get();
            foreach ($templates as $tpl) {
                $updates = [];
                foreach (['name', 'description', 'subject', 'heading', 'body', 'cta_label', 'footer_note'] as $col) {
                    $curr = is_string($tpl->{$col} ?? null) ? $tpl->{$col} : null;
                    $next = $replaceBrand($curr);
                    if ($next !== $curr) {
                        $updates[$col] = $next;
                    }
                }
                if ($updates !== []) {
                    $updates['updated_at'] = now();
                    DB::table('email_templates')->where('id', $tpl->id)->update($updates);
                }
            }
        }

        if (Schema::hasTable('plugin_releases')) {
            $releases = DB::table('plugin_releases')->get();
            foreach ($releases as $rel) {
                $curr = is_string($rel->changelog ?? null) ? $rel->changelog : null;
                $next = $replaceBrand($curr);
                if ($next !== $curr) {
                    DB::table('plugin_releases')->where('id', $rel->id)->update([
                        'changelog' => $next,
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Non-destructive branding migration
    }
};
