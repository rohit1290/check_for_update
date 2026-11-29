<?php

namespace CheckForUpdate\Actions;

use CheckForUpdate\GitDeployment;
use Elgg\Http\Response;

class DeployController {

	public function __invoke(\Elgg\Request $request): Response {
		if ($request->getMethod() !== 'POST') {
			return elgg_error_response(elgg_echo('check_for_update:deploy:post'));
		}

		$id = get_input('plugin_id');
		$plugin = is_string($id) ? (pluginGetList()[$id] ?? null) : null;
		if (!$plugin || !$plugin['github_url']) {
			return elgg_error_response(elgg_echo('check_for_update:deploy:invalid'));
		}

		$token = trim((string) elgg_get_plugin_from_id('check_for_update')?->getSetting('token'));
		$result = (new GitDeployment())->run($plugin['entity']->getPath(), $plugin['github_url'], $token);

		if ($result['changed']) {
			elgg_invalidate_caches();
		}

		elgg_log(elgg_echo('check_for_update:deploy:audit', [elgg_get_logged_in_user_guid(), $id, $result['message']]),
			$result['ok'] ? 'notice' : 'warning');
		return elgg_ok_response($result);
	}
}
