<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un paramètre de la plateforme (clé → valeur texte). Lire et écrire via App\Support\PlatformSettings.
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];
}
