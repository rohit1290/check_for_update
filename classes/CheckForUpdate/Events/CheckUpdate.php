<?php

namespace CheckForUpdate\Events;

class CheckUpdate {

	public static function Table(): bool {
		return elgg_call(ELGG_IGNORE_ACCESS | ELGG_SHOW_DISABLED_ENTITIES, function () {
			$complete = true;
			foreach (pluginGetList() as $plugin) {
				if ($plugin['github_url'] === '') {
					continue;
				}

				$path = "repos/{$plugin['owner']}/{$plugin['repo']}";
				$release = getGitProperty("$path/releases/latest", true);
				$tag = $release['tag_name'] ?? null;
				$tags = [];
				if ($release !== null && !check_for_update_is_version($tag)) {
					$tags = getGitProperty("$path/tags", true);
					if ($tags === []) {
						$repository = getGitProperty($path, true);
						if ($repository === []) {
							elgg_log(elgg_echo('check_for_update:log:unavailable', [$path]), 'warning');
							$complete = self::savePluginSetting($plugin, 'github_unavailable', '1') && $complete;
							continue;
						}
						if ($repository === null) {
							$tags = null;
						}
					}
					foreach ($tags ?? [] as $entry) {
						if (check_for_update_is_version($entry['name'] ?? null)) {
							$tag = $entry['name'];
							break;
						}
					}
				}

				$version = getGithubComposerVer($plugin['owner'], $plugin['repo']);
				$commits = self::countNewerCommits($plugin['entity']->getPath(), $path);

				foreach ([
					'github_tag_name' => $release === null || $tags === null ? null : self::normalizeVersion($tag),
					'github_composer' => $version === null ? null : self::normalizeVersion($version),
					'github_adv_commit' => $commits,
					'github_unavailable' => $release === null || $tags === null ? null : '0',
				] as $name => $value) {
					if ($value === null) {
						$complete = false;
					} elseif (!self::savePluginSetting($plugin, $name, $value)) {
						$complete = false;
					}
				}
			}

			if (!$complete) {
				return false;
			}

			return self::saveCheckSetting('github_update_time', time());
		});
	}

	public static function Elgg(): bool {
		$release = getGitProperty('repos/elgg/elgg/releases/latest');
		$tag = $release['tag_name'] ?? null;
		if (!check_for_update_is_version($tag)) {
			return false;
		}

		return self::saveCheckSetting('latest_release', self::normalizeVersion($tag));
	}

	public static function cron(): void {
		$plugins = self::Table();
		$core = self::Elgg();
		if (!$plugins || !$core) {
			elgg_log(elgg_echo('check_for_update:update:incomplete'), 'warning');
		}
	}

	private static function savePluginSetting(array $plugin, string $name, string $value): bool {
		if ((string) $plugin[$name] === $value || $plugin['entity']->setSetting($name, $value)) {
			return true;
		}

		elgg_log(elgg_echo('check_for_update:log:save', [$plugin['id'], $name]), 'warning');
		return false;
	}

	private static function saveCheckSetting(string $name, string|int $value): bool {
		if (elgg_get_plugin_from_id('check_for_update')?->setSetting($name, $value)) {
			return true;
		}

		elgg_log(elgg_echo('check_for_update:log:save', ['check_for_update', $name]), 'warning');
		return false;
	}

	private static function normalizeVersion(mixed $version): string {
		return check_for_update_is_version($version) ? ltrim($version, 'vV') : '-';
	}

	private static function countNewerCommits(string $directory, string $path): ?string {
		if (!file_exists($directory . '/.git') || !function_exists('exec')) {
			return '-';
		}

		$gitDir = rtrim($directory, '/') . '/.git';
		$sha = exec('git --git-dir=' . escapeshellarg($gitDir) . ' rev-parse --verify HEAD 2>/dev/null');
		if (!is_string($sha) || !preg_match('/^[a-f0-9]{40}$/D', $sha)) {
			elgg_log(elgg_echo('check_for_update:log:git_head', [$path]), 'warning');
			return '-';
		}

		$commits = getGitProperty("$path/commits?per_page=1");
		if ($commits === null) {
			return null;
		}

		$remoteHead = $commits[0]['sha'] ?? '';
		if (!preg_match('/^[a-f0-9]{40}$/D', $remoteHead)) {
			return '-';
		}
		if ($sha === $remoteHead) {
			return '0';
		}

		$comparison = getGitProperty("$path/compare/$sha...$remoteHead?per_page=1", true);
		if ($comparison === null) {
			return null;
		}
		// A local-only commit may be unknown to GitHub.
		$count = $comparison['ahead_by'] ?? null;
		return is_int($count) ? (string) $count : '-';
	}
}
