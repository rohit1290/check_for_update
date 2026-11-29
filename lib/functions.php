<?php

function pluginGetList(): array {
	return elgg_call(ELGG_IGNORE_ACCESS | ELGG_SHOW_DISABLED_ENTITIES, function () {
		$rows = [];
		$prefix = 'check_for_update:status:';

		foreach (elgg_get_plugins('any') as $plugin) {
			if (!$plugin || !is_dir($plugin->getPath())) {
				continue;
			}

			$id = $plugin->getID();
			$row = [
				'id' => $id,
				'github_url' => '',
				'owner' => '',
				'repo' => '',
				'github_tag_name' => $plugin->getMetadata('github_tag_name'),
				'github_composer' => $plugin->getMetadata('github_composer'),
				'github_adv_commit' => $plugin->getMetadata('github_adv_commit'),
				'github_unavailable' => $plugin->getMetadata('github_unavailable') ?? '0',
				'current_version' => '',
				'active' => null,
				'action_key' => $prefix . 'broken',
				'class' => 'bg-red',
				'entity' => $plugin,
			];

			try {
				$url = parse_url($plugin->getRepositoryURL());
				$path = trim($url['path'] ?? '', '/');
				if (strtolower($url['host'] ?? '') === 'github.com'
					&& preg_match('~^([a-z0-9-]+)/([a-z0-9_.-]+)(?:/|$)~i', $path, $parts)) {
					$row['owner'] = $parts[1];
					$row['repo'] = preg_replace('/\.git$/i', '', $parts[2]);
					if (strcasecmp($row['owner'], 'elgg') === 0) {
						continue;
					}
					$row['github_url'] = "https://github.com/{$row['owner']}/{$row['repo']}";
				}

				$row['current_version'] = $plugin->getVersion();
				$row['active'] = $plugin->isActive();
			} catch (\Throwable $e) {
				elgg_log(elgg_echo('check_for_update:log:broken', [$id, $e->getMessage()]), 'warning');
				$row['github_url'] = '';
				$rows[$id] = $row;
				continue;
			}

			// $pluginGetVersio = ''; // Unused variable.
			$versions = array_filter([$row['github_tag_name'], $row['github_composer']], 'check_for_update_is_version');
			$versions = array_map(fn ($version) => ltrim($version, 'vV'), $versions);
			usort($versions, 'version_compare');
			$latest = end($versions);
			$current = ltrim($row['current_version'], 'vV');

			if ((string) $row['github_unavailable'] === '1') {
				[$status, $class] = ['unavailable', 'bg-gray'];
			} elseif (!$row['active']) {
				[$status, $class] = ['inactive', 'bg-gray'];
			} elseif ($current === '0.1' || !check_for_update_is_version($current)) {
				[$status, $class] = ['no_version', 'bg-gray'];
			} elseif ($latest === false) {
				[$status, $class] = ['unknown', 'bg-gray'];
			} else {
				[$status, $class] = match (version_compare($current, $latest)) {
					-1 => ['update', 'bg-red'],
					0 => ['current', 'bg-green'],
					1 => ['ahead', 'bg-yellow'],
				};
			}

			$row['action_key'] = $prefix . $status;
			$row['class'] = $class;
			$rows[$id] = $row;
		}

		return $rows;
	});
}

function check_for_update_is_version($version): bool {
	return is_string($version) && preg_match('/^v?\d+(?:\.\d+)*(?:[-+._]?[a-z][a-z0-9.+_-]*)?$/iD', $version) === 1;
}

function getGithubComposerVer(string $user, string $repo): ?string {
	$data = getGitProperty("repos/$user/$repo/contents/elgg-plugin.php", true);
	if ($data === null) {
		return null;
	}

	$content = base64_decode($data['content'] ?? '', true);
	if (is_string($content) && preg_match("/['\"]version['\"]\s*=>\s*['\"]([^'\"]+)['\"]/", $content, $matches)) {
		return trim($matches[1]);
	}

	return '-';
}

function getGitProperty(string $path, bool $allowNotFound = false): ?array {
	$settings = elgg_get_plugin_from_id('check_for_update');
	$headers = [
		'Accept' => 'application/vnd.github+json',
		'User-Agent' => 'Elgg-check_for_update',
	];
	$token = trim((string) $settings?->getSetting('token'));
	if ($token) {
		$headers['Authorization'] = 'Bearer ' . $token;
	}

	static $client;
	$client ??= elgg_get_http_client(['timeout' => 15, 'connect_timeout' => 5]);
	try {
		$response = $client->get('https://api.github.com/' . $path, ['headers' => $headers, 'allow_redirects' => false]);
		if ($allowNotFound && $response->getStatusCode() === 404) {
			return [];
		}
		if ($response->getStatusCode() === 200) {
			$result = json_decode((string) $response->getBody(), true);
			if (is_array($result)) {
				return $result;
			}
		}
		$reason = 'HTTP ' . $response->getStatusCode();
		if ($response->getStatusCode() === 200) {
			$reason = elgg_echo('check_for_update:log:invalid_json');
		} elseif ($response->getHeaderLine('X-RateLimit-Remaining') === '0') {
			$reason .= ' (' . elgg_echo('check_for_update:log:rate_limit') . ')';
		}
	} catch (\GuzzleHttp\Exception\TransferException $e) {
		$context = method_exists($e, 'getHandlerContext') ? $e->getHandlerContext() : [];
		$reason = elgg_echo('check_for_update:log:transport', [$context['errno'] ?? $e->getCode()]);
	}

	elgg_log(elgg_echo('check_for_update:log:request', [$path, $reason]), 'warning');
	return null;
}

// function GitCompare($a, $b, $op) {
// 	return version_compare($a, $b, $op);
// }
