<?php

namespace App\Sites;

use App\Models\Monitor;
use App\Models\Project;
use App\Models\Site;
use App\Monitoring\ReviseMonitor;
use App\Probe\Target;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SaveSite
{
    public function __construct(private readonly ReviseMonitor $revision = new ReviseMonitor()) {}

    public function save(Project $project, ?Site $site, array $data): void
    {
        DB::transaction(function () use ($project, $site, $data): void {
            // Project settings and site edits serialize on the same row.
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            Gate::authorize('editSites', $locked);
            $workerIds = array_map('intval', $data['workers']);
            if ($locked->workers()->whereKey($workerIds)->count() !== count($workerIds)) {
                throw ValidationException::withMessages(['workers' => 'Выберите точки, разрешённые проекту.']);
            }

            $current = $site ? $locked->sites()->findOrFail($site->id) : new Site();
            $oldUrl = $current->url;
            $current->project_id = $locked->id;
            $current->name = $data['name'];
            $current->url = $data['url'];
            $current->paused = (bool) $data['paused'];
            $pause = $current->isDirty('paused') ? 'paused' : null;
            $stop = $current->isDirty('url') ? 'target_changed' : $pause;
            $current->save();
            $changes = $current->workers()->sync($workerIds);
            $changed = $stop || $changes['attached'] || $changes['detached'];

            $this->rule($current, 'http', true, $data, $changed, $stop);
            if (str_starts_with(strtolower($current->url), 'https://')) {
                $tls = $data['tls_enabled'] ?? $current->monitors()->where('type', 'tls')->value('enabled') ?? true;
                $sameEndpoint = $oldUrl && Target::host($oldUrl) === Target::host($current->url)
                    && (parse_url($oldUrl, PHP_URL_PORT) ?? 443) === (parse_url($current->url, PHP_URL_PORT) ?? 443);
                $this->rule($current, 'tls', (bool) $tls, $data, $changed, $sameEndpoint ? $pause : $stop);
            } elseif ($tls = $current->monitors()->where('type', 'tls')->lockForUpdate()->first()) {
                $this->revision->apply($tls, [], 'target_changed');
                $tls->delete();
            }
        }, 3);
    }

    public function delete(Project $project, Site $site): void
    {
        DB::transaction(function () use ($project, $site): void {
            $locked = Project::query()->lockForUpdate()->findOrFail($project->id);
            Gate::authorize('editSites', $locked);
            $current = $locked->sites()->findOrFail($site->id);
            foreach ($current->monitors()->lockForUpdate()->get() as $rule) {
                $this->revision->apply($rule, [], 'site_deleted');
            }
            $current->delete();
        }, 3);
    }

    private function rule(Site $site, string $type, bool $enabled, array $data, bool $changed, ?string $stop): void
    {
        /** @var Monitor $rule */
        $rule = $site->monitors()->lockForUpdate()->firstOrNew(['type' => $type]);
        $settings = [
            'enabled' => $enabled,
            'interval_seconds' => (int) $data[$type . '_interval'],
            'timeout_seconds' => (int) $data[$type . '_timeout'],
        ];
        if ($rule->exists && ($changed || (clone $rule)->fill($settings)->isDirty())) {
            $this->revision->apply($rule, $data['workers'], $stop ?? ($enabled ? null : 'disabled'));
        }
        $rule->fill($settings)->save();
    }
}
