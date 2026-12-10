<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Временная заявка на загрузку аудио до его привязки к вопросу.
 *
 * @property int $id Идентификатор заявки.
 * @property int $user_id Идентификатор пользователя, которому разрешена загрузка.
 * @property string $object_key Ключ аудиофайла в хранилище.
 * @property string $mime_type Заявленный MIME-тип файла.
 * @property int $size_bytes Заявленный размер файла в байтах.
 * @property Carbon $expires_at Срок действия заявки.
 * @property Carbon|null $attached_at Время привязки файла к вопросу или null, если файл ещё не использован.
 * @property Carbon $created_at Время создания заявки.
 * @property Carbon $updated_at Время последнего изменения заявки.
 * @property-read User $user Пользователь, которому принадлежит заявка.
 */
#[Fillable(['user_id', 'object_key', 'mime_type', 'size_bytes', 'expires_at', 'attached_at'])]
class AudioUploadIntent extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'expires_at' => 'datetime',
            'attached_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
