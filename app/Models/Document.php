<?php

namespace App\Models;

use App\Models\Concerns\HasNumericKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    use HasNumericKey;

    protected $guarded = ['id'];

    protected $casts = ['page_sizes' => 'array', 'restricted' => 'boolean', 'digitally_signed' => 'boolean'];

    /** Nome sem a extensão: o nome sugerido do envelope e o do documento assinado ("<nome>-ODSign.pdf"). */
    public function baseName(): string
    {
        return trim((string) preg_replace('/\.[^.]+$/', '', (string) $this->name));
    }

    public function envelope(): BelongsTo
    {
        return $this->belongsTo(Envelope::class);
    }

    public function fields(): HasMany
    {
        return $this->hasMany(Field::class);
    }
}
