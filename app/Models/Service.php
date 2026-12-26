<?php

namespace App\Models;

use App\Actions\Services\ServiceFields;
use App\Enums\DocumentKind;
use App\Enums\ServiceState;
use App\Models\Scopes\HideOtherCampusDrafts;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One completed extension service in the repository.
 */
#[ScopedBy([HideOtherCampusDrafts::class])]
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'state' => ServiceState::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'beneficiaries' => 'integer',
            'amount_spent' => 'decimal:2',
            'reader_suggestions' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function barangays(): BelongsToMany
    {
        return $this->belongsToMany(Barangay::class, 'service_barangay');
    }

    public function sectors(): BelongsToMany
    {
        return $this->belongsToMany(BeneficiarySector::class, 'service_sector');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function reportDocument(): HasOne
    {
        return $this->hasOne(Document::class)->where('kind', DocumentKind::AccomplishmentReport->value);
    }

    public function photos(): HasMany
    {
        return $this->documents()->where('kind', DocumentKind::Photo->value);
    }

    public function encoder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'encoded_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** Records that ended inside the school year, its first and last day included. */
    #[Scope]
    protected function endedIn(Builder $query, SchoolYear $year): void
    {
        $query->whereDate('end_date', '>=', $year->starts_on->toDateString())
            ->whereDate('end_date', '<=', $year->endsOn()->toDateString());
    }

    /** Where this record opens: the repository, or Deleted records once it is deleted. */
    public function pageUrl(): string
    {
        return route($this->trashed() ? 'deleted_services.show' : 'services.show', $this);
    }

    /**
     * A fingerprint of everything the record form edits. The form sends back the one it was opened with, so a save can
     * tell that somebody else changed the record meanwhile.
     */
    public function version(): string
    {
        $fields = array_map(fn (string $column) => (string) $this->getRawOriginal($column), ServiceFields::COLUMNS);
        $ids = fn (string $relation, string $key) => $this->{$relation}()->pluck($key)->map(fn ($id) => (int) $id)->sort()->values()->all();

        return sha1((string) json_encode([
            $this->getRawOriginal('state'), $fields,
            $ids('barangays', 'barangays.id'), $ids('sectors', 'beneficiary_sectors.id'), $ids('documents', 'documents.id'),
        ]));
    }

    /** A stand-in for the record this user is about to add, so policies can be asked about it (add form, publish check). */
    public static function newDraftFor(User $user): self
    {
        return new self([
            'campus_id' => $user->campus_id,
            'department_id' => $user->isDepartmentUploader() ? $user->department_id : null,
            'state' => ServiceState::Draft,
        ]);
    }
}
