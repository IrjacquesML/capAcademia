<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fichier Word envoyé mais pas encore importé : conservé le temps de l'aperçu du découpage.
 * Stocké hors du dossier public, rattaché à l'administrateur qui l'a envoyé, supprimé après 24 h.
 */
class PendingWordImport
{
    private const DIRECTORY = 'word-imports';

    private const LIFETIME_HOURS = 24;

    /**
     * @param  array{user_id: int, faculty_id: int, option_id: int, promotion_id: int, publish: bool, original_name: string}  $meta
     */
    private function __construct(public readonly string $token, public readonly array $meta) {}

    /**
     * @param  array{faculty_id: int, option_id: int, promotion_id: int, publish: bool}  $target
     */
    public static function store(User $user, UploadedFile $file, array $target): self
    {
        self::purgeExpired();

        $token = (string) Str::uuid();
        $meta = $target + [
            'user_id' => $user->id,
            'original_name' => $file->getClientOriginalName(),
        ];

        Storage::disk('local')->putFileAs(self::DIRECTORY, $file, $token.'.docx');
        Storage::disk('local')->put(self::DIRECTORY.'/'.$token.'.json', json_encode($meta, JSON_UNESCAPED_UNICODE));

        return new self($token, $meta);
    }

    /**
     * Retrouve un import en attente appartenant à cet utilisateur (sinon null).
     */
    public static function find(string $token, User $user): ?self
    {
        if (! Str::isUuid($token)) {
            return null;
        }

        $json = Storage::disk('local')->get(self::DIRECTORY.'/'.$token.'.json');
        $meta = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($meta) || (int) ($meta['user_id'] ?? 0) !== (int) $user->id
            || ! Storage::disk('local')->exists(self::DIRECTORY.'/'.$token.'.docx')) {
            return null;
        }

        return new self($token, $meta);
    }

    public function path(): string
    {
        return Storage::disk('local')->path(self::DIRECTORY.'/'.$this->token.'.docx');
    }

    public function delete(): void
    {
        Storage::disk('local')->delete([
            self::DIRECTORY.'/'.$this->token.'.docx',
            self::DIRECTORY.'/'.$this->token.'.json',
        ]);
    }

    private static function purgeExpired(): void
    {
        $limit = now()->subHours(self::LIFETIME_HOURS)->getTimestamp();

        foreach (Storage::disk('local')->files(self::DIRECTORY) as $file) {
            if (Storage::disk('local')->lastModified($file) < $limit) {
                Storage::disk('local')->delete($file);
            }
        }
    }
}
