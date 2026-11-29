<?php

echo elgg_view_field([
	'#label' => elgg_echo('check_for_update:settings:token'),
	'#type' => 'text',
	'name' => 'params[token]',
	'value' => $vars['entity']->getSetting('token'),
	'autocomplete' => 'off',
]);

// The GitHub API now uses bearer tokens, so the username field is obsolete.
// echo elgg_view_field([
// 	'#type' => 'text',
// 	'name' => 'params[git_username]',
// 	'value' => $vars['entity']->getSetting('git_username'),
// ]);
