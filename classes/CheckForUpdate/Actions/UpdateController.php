<?php
namespace CheckForUpdate\Actions;

use Elgg\Http\OkResponse;
use CheckForUpdate\Events\CheckUpdate;

class UpdateController extends \Elgg\Controllers\GenericAction {
  protected function validate(): void {
     elgg_admin_gatekeeper();
  }
  
  protected function execute(): void {
    echo "Plugin update check started." . PHP_EOL;
    CheckUpdate::Table();
    echo "Plugin update check completed." . PHP_EOL;
    echo "Elgg update check started." . PHP_EOL;
    CheckUpdate::Elgg();
    echo "Elgg update check completed." . PHP_EOL;
  }
  
  protected function success(): OkResponse {
    return elgg_ok_response('', elgg_echo('admin:administer_utilities:check_for_update:sucess'));
  }
  
}
 ?>