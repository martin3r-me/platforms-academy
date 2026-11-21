<?php

namespace Platform\Academy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Symfony\Component\Uid\UuidV7;

/**
 * Ein Merksatz einer Lektion: was sie fürs Handeln heißt (Vorgehen oder Grenze, mit Anlass).
 * Entwurf vom Lehrer, Freigabe durch einen anderen Menschen (Autor) — erst freigegebene gehen an Lernende.
 */
class AcademyLessonTakeaway extends Model
{
    protected $table = 'academy_lesson_takeaways';

    public const STATUS_DRAFT = 'draft';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_RETIRED = 'retired';

    public const KINDS = ['rule', 'avoid'];

    protected $fillable = [
        'uuid', 'team_id', 'academy_lesson_id', 'kind', 'trigger', 'text', 'why', 'status',
        'lesson_hash', 'drafted_by_user_id', 'reviewed_by_user_id', 'reviewed_at', 'sort_order',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if (! $model->uuid) {
                $model->uuid = (string) UuidV7::generate();
            }
        });
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(AcademyLesson::class, 'academy_lesson_id');
    }

    /** Stand des Lektionsinhalts (ändert er sich, sind die Merksätze neu zu entwerfen). */
    public static function hashOf(AcademyLesson $lesson): string
    {
        return hash('sha256', (string) $lesson->title . "\n" . (string) $lesson->content);
    }
}
