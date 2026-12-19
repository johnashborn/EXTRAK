<?php

namespace App\Models;

use App\Enums\CopyType;
use App\Enums\DocumentKind;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file attached to a service (report, attendance sheet, photo and so on).
 */
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => DocumentKind::class,
            'copy_type' => CopyType::class,
            'size' => 'integer',
        ];
    }

    private const OPEN_INLINE = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    private const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    private const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** The in-browser renderer for this file: 'docx', 'xlsx', or null when the browser opens it itself or can't show it. */
    public function viewerKind(): ?string
    {
        $extension = strtolower(pathinfo($this->original_name, PATHINFO_EXTENSION));
        // Servers often sniff Office files as a plain zip or as unknown bytes, so the extension decides then.
        $generic = in_array($this->mime, ['application/octet-stream', 'application/zip', 'application/x-zip-compressed'], true);

        return match (true) {
            $this->mime === self::DOCX_MIME || ($generic && $extension === 'docx') => 'docx',
            $this->mime === self::XLSX_MIME || ($generic && $extension === 'xlsx') => 'xlsx',
            default => null,
        };
    }

    /** Where the View button goes: PDFs and images open inline, Word and Excel get the viewer page, the rest have no View. */
    public function viewUrl(): ?string
    {
        if (in_array($this->mime, self::OPEN_INLINE, true)) {
            return route('documents.show', $this);
        }

        return $this->viewerKind() ? route('documents.view', $this) : null;
    }

    /** Includes a deleted record, whose files ServicePolicy::view() opens only to those who may see deleted records. */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class)->withTrashed();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
