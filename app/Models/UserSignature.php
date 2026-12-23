<?php

namespace App\Models;

use App\Services\Storage\DocumentStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Assinatura guardada da pessoa (Configurações › Assinatura), usada nos documentos que ela assina: uma só, na pasta dela. */
class UserSignature extends Model
{
    protected $fillable = ['user_id', 'full_name', 'initials', 'type', 'font', 'signature_path', 'initials_path', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Guarda a assinatura no lugar da anterior, que sai com as imagens. A imagem é sempre um arquivo da pessoa (users/{id}):
     * a do documento que ela assinou é do envelope, e cada um pode ser excluído sem levar o outro.
     *
     * @param  array{full_name: string, initials: string, type: string, font?: ?string}  $data
     * @param  string  $signature  PNG já conferido
     */
    public static function replace(User $user, array $data, string $signature, ?string $initials = null): self
    {
        $storage = app(DocumentStorage::class);
        $base = "users/{$user->id}/signature-".Str::random(8);
        $path = $storage->put("{$base}.png", $signature);
        $initialsPath = $initials ? $storage->put("{$base}-initials.png", $initials) : null;
        $previous = $user->signatures()->get();
        $saved = $user->signatures()->create([
            'full_name' => $data['full_name'], 'initials' => $data['initials'], 'type' => $data['type'], 'font' => $data['font'] ?? null,
            'signature_path' => $path, 'initials_path' => $initialsPath, 'is_default' => true,
        ]);
        $previous->each(fn (self $old) => $old->erase($storage));

        return $saved;
    }

    /** Exclui a assinatura e as imagens da pasta da pessoa. A que aponta para o arquivo de um envelope deixa o arquivo com ele. */
    public function erase(DocumentStorage $storage): void
    {
        $this->delete();
        foreach (array_filter([$this->signature_path, $this->initials_path]) as $file) {
            if (str_starts_with($file, "users/{$this->user_id}/")) {
                $storage->delete($file);
            }
        }
    }
}
