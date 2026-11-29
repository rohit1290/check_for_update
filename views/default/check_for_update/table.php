<?php

$encode = ['encode_text' => true];
$lastRun = (int) elgg_get_plugin_setting('github_update_time', 'check_for_update');
echo elgg_format_element('div', ['class' => 'elgg-text-help mbm'],
	elgg_format_element('div', [], elgg_echo('check_for_update:table:last_run', [
		$lastRun > 0 ? date('d M Y H:i:s', $lastRun) : elgg_echo('check_for_update:table:never'),
	]), $encode)
	. elgg_format_element('div', [], elgg_echo('check_for_update:table:current_time', [
		date('d M Y H:i:s'),
	]), $encode)
);

$head = '';
foreach (['id', 'owner', 'tag', 'composer', 'commits', 'version', 'status', 'action'] as $column) {
	$head .= elgg_format_element('th', ['scope' => 'col'], elgg_echo("check_for_update:table:$column"), $encode);
}

elgg_import_esm('check_for_update/deploy');

$body = '';
foreach (pluginGetList() as $plugin) {
	$id = $plugin['github_url'] === '' ? htmlspecialchars($plugin['id'], ENT_QUOTES, 'UTF-8') :
		elgg_view('output/url', [
			'href' => $plugin['github_url'],
			'text' => $plugin['id'],
			'encode_text' => true,
			'target' => '_blank',
			'rel' => 'noopener noreferrer',
		]);

	$row = elgg_format_element('td', [], $id);
	foreach (['owner', 'github_tag_name', 'github_composer', 'github_adv_commit', 'current_version'] as $column) {
		$row .= elgg_format_element('td', [], (string) ($plugin[$column] ?? '-'), $encode);
	}

	$status = match ($plugin['active']) {
		true => elgg_echo('check_for_update:plugin:active'),
		false => elgg_echo('check_for_update:plugin:inactive'),
		default => '-',
	};
	$row .= elgg_format_element('td', [], $status, $encode);
	$action = elgg_format_element('div', [], elgg_echo($plugin['action_key']), $encode);
	if ($plugin['github_url'] !== '' && is_dir($plugin['entity']->getPath() . '/.git')) {
		$action .= elgg_view('input/button', [
			'type' => 'button',
			'text' => elgg_echo('check_for_update:deploy:button'),
			'data-check-for-update-plugin' => $plugin['id'],
			'data-confirm-message' => elgg_echo('check_for_update:deploy:confirm', [$plugin['id']]),
		]);
	}
	$row .= elgg_format_element('td', ['class' => $plugin['class']], $action);
	$body .= elgg_format_element('tr', [], $row);
}

echo elgg_format_element('table', ['class' => 'elgg-list elgg-table check-for-update-table'],
	elgg_format_element('thead', [], elgg_format_element('tr', [], $head))
	. elgg_format_element('tbody', [], $body)
);

echo elgg_format_element('style', [], '
	.check-for-update-table .bg-green { background-color: #d6f4e4; }
	.check-for-update-table .bg-red { background-color: #fce0dd; }
	.check-for-update-table .bg-yellow { background-color: #fff1ce; }
	.check-for-update-table .bg-gray { background-color: #eff0f2; }
	.check-for-update-table td[class^="bg-"] { color: #242424; }
');

echo elgg_format_element('dialog', ['id' => 'check-for-update-deploy', 'aria-labelledby' => 'check-for-update-deploy-title'],
	elgg_format_element('h2', ['id' => 'check-for-update-deploy-title'], elgg_echo('check_for_update:deploy:title'), $encode)
	. elgg_format_element('p', [
		'data-update-status' => true,
		'data-running' => elgg_echo('check_for_update:deploy:running'),
		'data-transport-error' => elgg_echo('check_for_update:deploy:transport'),
		'role' => 'status',
	])
	. elgg_format_element('pre', ['data-update-log' => true, 'style' => 'max-height: 50vh; overflow: auto; white-space: pre-wrap;'])
	. elgg_format_element('form', ['method' => 'dialog'], elgg_view('input/submit', [
		'text' => elgg_echo('check_for_update:deploy:close'),
	]))
);
