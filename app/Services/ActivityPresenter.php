<?php

namespace App\Services;

use App\Enums\DocumentKind;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Document;
use App\Models\SchoolYear;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Turns activity log rows into something a person can read: which record the entry is about (with a link when the
 * viewer can open it) and a sentence for what was logged. Subjects are loaded in one query per type, never per row.
 */
class ActivityPresenter
{
    /**
     * @param  Collection<int, ActivityLog>  $entries
     * @return array<int, array{subject: array{label: string, code: ?string, url: ?string, note: ?string}, details: string}>
     */
    public function present(Collection $entries, User $viewer): array
    {
        $subjects = $this->loadSubjects($entries);
        $presented = [];

        foreach ($entries as $entry) {
            $subject = $subjects[$entry->subject_type][$entry->subject_id] ?? null;

            $presented[$entry->id] = [
                'subject' => $this->subject($entry, $subject, $viewer),
                'details' => $this->details($entry),
            ];
        }

        return $presented;
    }

    /**
     * @param  Collection<int, ActivityLog>  $entries
     * @return array<string, array<int, Model>>
     */
    private function loadSubjects(Collection $entries): array
    {
        $loaded = [];

        foreach ($entries->groupBy('subject_type') as $type => $group) {
            if (! class_exists($type) || ! is_subclass_of($type, Model::class)) {
                continue;
            }

            $query = $type::query()->withoutGlobalScopes();
            if (in_array(SoftDeletes::class, class_uses_recursive($type), true)) {
                $query->withTrashed();
            }
            if ($type === Department::class) {
                $query->with('campus');
            }

            $loaded[$type] = $query->whereKey($group->pluck('subject_id')->unique()->all())->get()->keyBy->getKey()->all();
        }

        return $loaded;
    }

    /**
     * @return array{label: string, code: ?string, url: ?string, note: ?string}
     */
    private function subject(ActivityLog $entry, ?Model $subject, User $viewer): array
    {
        $fallback = ['label' => class_basename($entry->subject_type).' #'.$entry->subject_id, 'code' => null, 'url' => null, 'note' => 'no longer exists'];

        // A removed school year has no row left to name it, so its name comes from what was logged: the name itself,
        // or for a moved start, the new date.
        if ($subject === null && $entry->subject_type === SchoolYear::class) {
            $logged = (array) $entry->getAttribute('changes');
            $fallback['label'] = $logged['name']
                ?? (isset($logged['to']) ? (new SchoolYear(['starts_on' => $logged['to']]))->name() : $fallback['label']);
        }

        // A target is named from what was logged, which still reads after its row was removed.
        if (in_array($entry->action, ['target_set', 'department_target_set'], true)) {
            $logged = (array) $entry->getAttribute('changes');
            $whose = $logged['department'] ?? $logged['campus'] ?? null;
            // Department codes repeat between campuses, so a department's entry says which campus.
            $note = array_filter([isset($logged['department']) ? $logged['campus'] ?? null : null, $logged['school_year'] ?? null]);

            return [
                'label' => $whose === null ? 'University target' : "{$whose} target",
                'code' => null, 'url' => null, 'note' => implode(" \u{00B7} ", $note) ?: null,
            ];
        }

        return match (true) {
            $subject === null => $fallback,
            $subject instanceof SchoolYear => ['label' => $subject->name(), 'code' => null, 'url' => null, 'note' => null],
            $subject instanceof Service => [
                'label' => $subject->title ?: 'Untitled draft',
                'code' => $subject->code,
                'url' => $viewer->can('view', $subject) ? $subject->pageUrl() : null,
                'note' => $subject->trashed() ? 'deleted' : null,
            ],
            $subject instanceof Document => ['label' => $subject->original_name, 'code' => null, 'url' => null, 'note' => null],
            $subject instanceof User => ['label' => $subject->name, 'code' => null, 'url' => null, 'note' => null],
            $subject instanceof Department => ['label' => $subject->label(), 'code' => null, 'url' => null, 'note' => $subject->campus->name.' Campus'],
            default => ['label' => (string) ($subject->getAttribute('name') ?? $fallback['label']), 'code' => null, 'url' => null, 'note' => null],
        };
    }

    private function details(ActivityLog $entry): string
    {
        $c = (array) $entry->getAttribute('changes');
        $type = $c['type'] ?? null;
        $thing = $type !== null ? Str::singular($type) : 'item';

        return match ($entry->action) {
            'created' => 'Started a draft.',
            'updated' => $c === [] ? 'Saved with no changes.' : 'Changed '.$this->fieldList(array_keys($c)).'.',
            'published' => isset($c['code']) ? "Published with reference code {$c['code']}." : 'Published.',
            'discarded' => 'Draft discarded.',
            'deleted' => 'Deleted'.(filled($c['reason'] ?? null) ? ". Reason: {$c['reason']}" : '').(preg_match('/[.!?]$/', trim((string) ($c['reason'] ?? ''))) ? '' : '.'),
            'document_added' => 'Added '.$this->kind($c).($c['original_name'] ?? null ? ": {$c['original_name']}." : '.'),
            'document_removed' => 'Removed '.$this->kind($c).($c['original_name'] ?? null ? ": {$c['original_name']}." : '.'),
            'document_viewed' => 'Opened the file.',
            'document_downloaded' => 'Downloaded the file.',
            'user_invited' => 'Invited as '.$this->roleLabel($c['role'] ?? null).'.'.$this->outsideEmail($c),
            'sign_in_link_made' => 'Made a new sign-in link.',
            'user_updated' => $c === [] ? 'Saved with no changes.' : 'Changed '.$this->fieldList(array_keys(Arr::except($c, 'outside_email'))).'.'.$this->outsideEmail($c),
            'president_changed' => 'Made University President'.($c['from'] ?? [] ? ' (handed over from '.implode(', ', (array) $c['from']).')' : '').'.',
            'user_deactivated' => 'Can no longer sign in.',
            'user_reactivated' => 'Can sign in again.',
            'reference_added' => "Added a {$thing}.",
            'reference_renamed' => 'Renamed from '.$this->names($c['from'] ?? []).' to '.$this->names($c['to'] ?? []).'.',
            'reference_hidden' => "Hid the {$thing} from new records.",
            'reference_shown' => "Showed the {$thing} again.",
            'school_year_added' => 'Added '.($c['name'] ?? 'a school year').', starting '.$this->date($c['starts_on'] ?? null).'.',
            'school_year_changed' => 'Moved the start from '.$this->date($c['from'] ?? null).' to '.$this->date($c['to'] ?? null).'.',
            'school_year_removed' => 'Removed '.($c['name'] ?? 'a school year').'.',
            'target_set', 'department_target_set' => $this->targetSet($c),
            default => Str::ucfirst(str_replace('_', ' ', $entry->action)).'.',
        };
    }

    /**
     * @param  array<string, mixed>  $change
     */
    private function targetSet(array $change): string
    {
        $name = $change['department'] ?? $change['campus'] ?? null;
        $whose = $name === null ? 'the university' : "{$name}'s";
        $target = "{$whose} target for ".($change['school_year'] ?? 'a school year');
        $services = fn (mixed $n) => $n.((int) $n === 1 ? ' service' : ' services');
        $from = $change['from'] ?? null;
        $to = $change['to'] ?? null;

        if ($to === null) {
            return "Removed {$target}".($from === null ? '' : ' (was '.$services($from).')').'.';
        }

        return "Set {$target} to ".$services($to).($from === null ? '' : " (was {$from})").'.';
    }

    /** "11 Aug 2026" from a logged `Y-m-d`. */
    private function date(mixed $value): string
    {
        return filled($value) ? Carbon::parse($value)->format('j M Y') : 'an unknown date';
    }

    /** The role's label. Old log rows say `campus_uploader`, which became the Extension Director. */
    private function roleLabel(mixed $role): string
    {
        $role = $role === 'campus_uploader' ? Role::ExtensionDirector->value : (string) $role;

        return Role::tryFrom($role)?->label() ?? 'a user';
    }

    /** The President's reason for letting in an email that is not a BISU account, when there is one. */
    private function outsideEmail(array $changes): string
    {
        $reason = trim((string) ($changes['outside_email'] ?? ''));

        return $reason === '' ? '' : ' Not a BISU email: '.$reason.(preg_match('/[.!?]$/', $reason) ? '' : '.');
    }

    /**
     * @param  list<string|int>  $fields
     */
    private function fieldList(array $fields): string
    {
        $names = collect($fields)->map(fn ($field) => match ((string) $field) {
            'barangay_ids' => 'barangays',
            'sector_ids' => 'sectors',
            'beneficiaries' => 'people reached',
            'amount_spent' => 'amount spent',
            default => str_replace('_', ' ', preg_replace('/_id$/', '', (string) $field)),
        })->values();

        return $names->count() > 1
            ? $names->slice(0, -1)->implode(', ').' and '.$names->last()
            : (string) $names->first();
    }

    /**
     * @param  array<string, mixed>  $change
     */
    private function kind(array $change): string
    {
        return Str::lower((DocumentKind::tryFrom((string) ($change['kind'] ?? ''))?->label() ?? 'a file'));
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function names(array $values): string
    {
        return collect($values)->map(fn ($value) => "\u{201C}{$value}\u{201D}")->implode(' ');
    }
}
