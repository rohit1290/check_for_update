<?php

namespace CheckForUpdate;

final class GitDeployment {

	private array $log = [];

	public function run(string $directory, string $url, string $token): array {
		$gitDir = rtrim($directory, '/') . '/.git';
		if (!is_dir($gitDir) || !function_exists('proc_open')) {
			return $this->result('unsupported');
		}
		if (!is_writable($directory) || !is_writable($gitDir)) {
			return $this->result('permissions');
		}

		$lock = @fopen($gitDir . '/check-for-update.lock', 'c');
		if (!$lock) {
			return $this->result('permissions');
		}
		try {
			if (!flock($lock, LOCK_EX | LOCK_NB)) {
				return $this->result('busy');
			}

			return $this->deploy($directory, $gitDir, $url, $token);
		} finally {
			fclose($lock);
		}
	}

	private function deploy(string $directory, string $gitDir, string $url, string $token): array {
		$git = ['git', '--git-dir=' . $gitDir, '--work-tree=' . $directory,
			'-c', 'core.hooksPath=/dev/null', '-c', 'core.fsmonitor=false', '-c', 'submodule.recurse=false'];
		$env = [
			'PATH' => getenv('PATH') ?: '/usr/bin:/bin',
			'GIT_CONFIG_NOSYSTEM' => '1',
			'GIT_CONFIG_GLOBAL' => '/dev/null',
			'GIT_TERMINAL_PROMPT' => '0',
			'GIT_ALLOW_PROTOCOL' => 'https',
		];

		[$ok, $branch] = $this->git($git, ['symbolic-ref', '--quiet', '--short', 'HEAD'], $env);
		if (!$ok) {
			return $this->result('detached');
		}

		[$ok, $before] = $this->git($git, ['rev-parse', '--verify', 'HEAD'], $env);
		if (!$ok) {
			return $this->result('failed');
		}

		[$ok, $status] = $this->git($git, ['status', '--porcelain', '--untracked-files=all'], $env);
		if (!$ok || $status !== '') {
			return $this->result($ok ? 'dirty' : 'failed');
		}

		if ($token !== '') {
			// GitHub Git over HTTPS accepts the token as the Basic password.
			$env['GIT_CONFIG_COUNT'] = '1';
			$env['GIT_CONFIG_KEY_0'] = 'http.https://github.com/.extraHeader';
			$env['GIT_CONFIG_VALUE_0'] = 'Authorization: Basic ' . base64_encode('x-access-token:' . $token);
		}

		[$ok] = $this->git($git, [
			'-c', 'credential.helper=', '-c', 'http.followRedirects=false',
			'-c', 'http.lowSpeedLimit=1', '-c', 'http.lowSpeedTime=30', '-c', 'http.sslVerify=true',
			'fetch', '--no-tags', '--no-recurse-submodules', '--', $url, 'refs/heads/' . $branch,
		], $env, $token);
		unset($env['GIT_CONFIG_COUNT'], $env['GIT_CONFIG_KEY_0'], $env['GIT_CONFIG_VALUE_0']);
		if (!$ok) {
			return $this->result('failed');
		}

		[$ok, $target] = $this->git($git, ['rev-parse', '--verify', 'FETCH_HEAD^{commit}'], $env);
		if (!$ok) {
			return $this->result('failed');
		}
		if ($target === $before) {
			return $this->result('current', true);
		}

		[$ok] = $this->git($git, ['merge-base', '--is-ancestor', $before, $target], $env);
		if (!$ok) {
			return $this->result('diverged');
		}

		[$ok, $head] = $this->git($git, ['rev-parse', '--verify', 'HEAD'], $env);
		[$clean, $status] = $this->git($git, ['status', '--porcelain', '--untracked-files=all'], $env);
		if (!$ok || !$clean || $head !== $before || $status !== '') {
			return $this->result('dirty');
		}
		[$ok] = $this->git($git, ['merge', '--ff-only', '--no-edit', '--no-overwrite-ignore', $target], $env);
		return $ok ? $this->result('updated', true, true) : $this->result('failed');
	}

	private function git(array $git, array $arguments, array $env, string $token = ''): array {
		$this->log[] = 'git ' . implode(' ', $arguments);
		$output = tmpfile();
		if (!$output) {
			return [false, ''];
		}

		try {
			$process = @proc_open(array_merge($git, $arguments), [
				0 => ['file', '/dev/null', 'r'],
				1 => $output,
				2 => $output,
			], $pipes, null, $env);
			if (!is_resource($process)) {
				return [false, ''];
			}

			$exit = proc_close($process);
			rewind($output);
			$text = trim((string) stream_get_contents($output, 16384));
			if ($token !== '') {
				$text = str_replace([$token, base64_encode('x-access-token:' . $token)], '[redacted]', $text);
			}
			if ($text !== '') {
				$this->log[] = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
			}

			return [$exit === 0, $text];
		} finally {
			fclose($output);
		}
	}

	private function result(string $key, bool $ok = false, bool $changed = false): array {
		return [
			'ok' => $ok,
			'changed' => $changed,
			'message' => elgg_echo('check_for_update:deploy:' . $key),
			'log' => implode("\n\n", $this->log),
		];
	}
}
