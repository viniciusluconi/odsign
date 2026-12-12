<?php

use App\Models\WhatsappAction;
use App\Services\WhatsApp\TemplateSchema;
use App\Services\WhatsApp\WhatsAppActions;
use Illuminate\Database\Migrations\Migration;

/**
 * Assinatura pelo WhatsApp (11/12/2026): as ações signing_whatsapp e signing_whatsapp_signed ficaram com os parâmetros
 * trocados (o nome no lugar de quem enviou, o assunto no lugar do código do documento e, no assinado, o código no lugar de
 * quem enviou, porque o texto do modelo mudou depois da associação). Com o modelo recomendado de mesmo texto, a
 * correspondência certa é conhecida: associa de novo. Modelos diferentes do recomendado ficam como estão.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (WhatsappAction::with('template')->whereIn('action', ['signing_whatsapp', 'signing_whatsapp_signed'])->get() as $a) {
            $t = $a->template;
            $def = WhatsAppActions::get($a->action);
            if (! $t || ! $def || ! ($hint = TemplateSchema::hint($t))) {
                continue;
            }
            if (! $t->variables) {
                $t->update(['variables' => $hint]);
            }
            $a->update(['mapping' => TemplateSchema::autoMapping($t, $def['variables'])]);
        }
    }

    public function down(): void {}
};
