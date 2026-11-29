import Ajax from 'elgg/Ajax';

const dialog = document.querySelector('#check-for-update-deploy');
const status = dialog.querySelector('[data-update-status]');
const log = dialog.querySelector('[data-update-log]');
const ajax = new Ajax();
let updating = false;

document.addEventListener('click', async (event) => {
	const button = event.target.closest('[data-check-for-update-plugin]');
	if (!button || updating || !window.confirm(button.dataset.confirmMessage)) {
		return;
	}

	updating = true;
	button.disabled = true;
	status.textContent = status.dataset.running;
	log.textContent = '';
	dialog.showModal();

	try {
		const result = await ajax.action('check_for_update/deploy', {
			data: {plugin_id: button.dataset.checkForUpdatePlugin},
			showSuccessMessages: false,
		});
		status.textContent = result.message;
		log.textContent = result.log;
	} catch {
		status.textContent = status.dataset.transportError;
	} finally {
		updating = false;
		button.disabled = false;
	}
});
