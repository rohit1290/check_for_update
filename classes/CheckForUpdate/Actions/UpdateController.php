<?php

namespace CheckForUpdate\Actions;

use CheckForUpdate\Events\CheckUpdate;
use Elgg\Exceptions\HttpException;
use Elgg\Http\OkResponse;

class UpdateController extends \Elgg\Controllers\GenericAction {

	protected function execute(): void {
		// elgg_admin_gatekeeper(); // The action registration enforces admin access.
		$plugins = CheckUpdate::Table();
		$core = CheckUpdate::Elgg();
		if (!$plugins || !$core) {
			throw new HttpException(elgg_echo('check_for_update:update:incomplete'));
		}
	}

	protected function success(): OkResponse {
		return elgg_ok_response('', elgg_echo('check_for_update:update:success'));
	}
}
