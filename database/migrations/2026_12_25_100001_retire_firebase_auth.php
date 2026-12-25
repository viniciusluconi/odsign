<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * O ODSign deixou de usar o Firebase Authentication (docs/integracoes/firebase-auth.md): saem as funcionalidades
 * auth.firebase.*, e a integração dos códigos por SMS fica desligada. As colunas (users.firebase_uid, firebase_synced_at,
 * two_factor_firebase_id e api_tokens.firebase_uid) e o registro da integração saem depois da transição, com o firebase:purge.
 */
return new class extends Migration
{
    public function up(): void
    {
        $keys = ['auth.firebase.web', 'auth.firebase.apps', 'auth.firebase.mfa'];
        DB::table('feature_overrides')->whereIn('feature_key', $keys)->delete();
        DB::table('features')->whereIn('key', $keys)->delete();
        DB::table('settings')->where('key', 'firebase.mirror')->delete();
        DB::table('integrations')->where('type', 'firebase_sms')->update(['active' => false]);
        Cache::forget('features.data');
        Cache::forget('settings.all');
    }

    public function down(): void {}
};
