<?php

$count = 0;
foreach (pluginGetList() as $plugin) {
	if ($plugin['action_key'] === 'check_for_update:status:update') {
		$count++;
	}
}

$title = elgg_echo('check_for_update:alert:title');
if ($count > 0) {
	$message = $count === 1
		? elgg_echo('check_for_update:alert:plugins:one')
		: elgg_echo('check_for_update:alert:plugins:many', [$count]);
	$link = elgg_view('output/url', [
		'href' => 'admin/administer_utilities/check_for_update_view',
		'text' => elgg_echo('check_for_update:alert:details'),
	]);
	echo elgg_view_message('error', elgg_format_element('p', [], $message, ['encode_text' => true]) . $link, ['title' => $title]);
}

$latest = elgg_get_plugin_setting('latest_release', 'check_for_update');
if (check_for_update_is_version($latest) && version_compare(elgg_get_release(), ltrim($latest, 'vV'), '<')) {
	echo elgg_view_message('error', elgg_format_element('p', [],
		elgg_echo('check_for_update:alert:core', [$latest]), ['encode_text' => true]
	), ['title' => $title]);
}
