<?php

declare(strict_types=1);

namespace App\Domain\Documents\Models;

use App\Domain\Documents\Enums\DocumentKind;
use App\Domain\Documents\Enums\TextStatus;
use App\Domain\Groups\Models\Membership;
use App\Domain\Groups\Tenancy\BelongsToGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One version of a group document (SPEC §9). The newest version of each title is the current one; older versions stay
 * readable.
 *
 * @property string $id
 * @property string $group_id
 * @property DocumentKind $kind
 * @property string $title
 * @property int $version
 * @property string $path
 * @property string $filename
 * @property string $extension
 * @property int $size_bytes
 * @property TextStatus $text_status
 * @property string|null $text
 * @property string|null $uploaded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Membership|null $uploader
 */
#[Fillable(['kind', 'title', 'version', 'path', 'filename', 'extension', 'size_bytes', 'text_status', 'text', 'uploaded_by'])]
#[Hidden(['path', 'text'])]
class Document extends Model
{
    use BelongsToGroup, HasUlids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'text_status' => TextStatus::class,
            'version' => 'integer',
            'size_bytes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Membership, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'uploaded_by');
    }

    /**
     * The newest version of each title.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->whereRaw('version = (select max(d2.version) from documents d2 where d2.group_id = documents.group_id and d2.title = documents.title)');
    }
}
