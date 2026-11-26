"""Isolated orchestration tests: no SSH, packages, services or production files are touched."""
import os
import pty
import pwd
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
SHA = 'b' * 40
MOCK = r'''#!/usr/bin/env bash
set -eu
cmd="$(basename "$0")"
printf '%s %s\n' "$cmd" "$*" >> "$AUDIT_TRACE"
case "$cmd" in
  node) [[ "$*" != -p* ]] || printf '22\n'; exit 0 ;;
  git)
    case "$*" in
      'status --porcelain --untracked-files=normal') [[ "${AUDIT_DIRTY:-}" != yes ]] || printf ' M example.php\n'; exit 0 ;;
      'branch --show-current') printf '%s\n' "${AUDIT_BRANCH:-main}"; exit 0 ;;
      'remote get-url origin') printf 'git@github.com:org/repo.git\n'; exit 0 ;;
      'rev-parse HEAD') cat "$AUDIT_SHA"; exit 0 ;;
      'rev-parse refs/remotes/origin/main') printf '%s\n' "$DEPLOY_TARGET_SHA"; exit 0 ;;
      'fetch origin main') [[ "${FAIL_STAGE:-}" != git ]] ;;
      'pull --ff-only origin main') printf '%s\n' "$DEPLOY_TARGET_SHA" > "$AUDIT_SHA" ;;
    esac ;;
  composer) [[ "${FAIL_STAGE:-}" != composer ]] ;;
  npm) [[ "${FAIL_STAGE:-}" != npm ]] ;;
  php)
    if [[ "$*" == *'/composer install '* || "$*" == *'/composer check-platform-'* ]]; then
      [[ "${FAIL_STAGE:-}" != composer ]] || exit 30
    fi
    [[ "${FAIL_STAGE:-}" != migration || "$*" != 'artisan migrate --force' ]] || exit 31
    [[ "${FAIL_STAGE:-}" != meta || "$*" != 'artisan app:integrations:check' ]] || exit 32
    [[ "${FAIL_STAGE:-}" != seed || "$*" != *'--confirm-plan='* ]] || exit 33
    if [[ "$*" == *'artisan inventory:replace'* ]]; then
      [[ "${FAIL_STAGE:-}" != input || "$*" != *'--source-only'* ]] || exit 37
      [[ "${FAIL_STAGE:-}" != preflight || "$*" != *'--dry-run'* ]] || exit 38
      result=READY
      [[ "$*" != *'--confirm-plan='* ]] || result=SUCCESS
      printf '{"result":"%s","source_fingerprint":"%s","plan_fingerprint":"%s","backup":"/tmp/mock-inventory-backup","smoke":{"vehicle":"/inventory/test-car","image":"/storage/vehicles/inventory-releases/11111111-1111-1111-1111-111111111111/1ftfw1rg0rfa12345/large/001.webp"}}\n' "$result" "$AUDIT_FINGERPRINT" "$AUDIT_FINGERPRINT"
    elif [[ "$*" == *'artisan inventory:restore'* ]]; then
      [[ "${FAIL_STAGE:-}" != recovery ]] || exit 41
      printf '{"result":"READY","plan_fingerprint":"%s"}\n' "$AUDIT_FINGERPRINT"
    elif [[ "$*" == '-r '* ]]; then
      if [[ "$*" == *'["smoke"]["vehicle"]'* ]]; then printf '/inventory/test-car'; exit 0; fi
      if [[ "$*" == *'["smoke"]["image"]'* ]]; then printf '/storage/vehicles/inventory-releases/11111111-1111-1111-1111-111111111111/1ftfw1rg0rfa12345/large/001.webp'; exit 0; fi
      if [[ "$*" == *'["backup"]'* ]]; then printf '/tmp/mock-inventory-backup'; exit 0; fi
      [[ "${FAIL_STAGE:-}" != checksum ]] || { printf 'incorrect'; exit 0; }
      printf '%s' "$AUDIT_FINGERPRINT"
    fi
    [[ "${FAIL_STAGE:-}" != storage || "$*" != 'artisan inventory:storage-check --repair' ]] || exit 34 ;;
  curl) [[ "${FAIL_STAGE:-}" != health && "${FAIL_STAGE:-}" != recovery ]] ;;
  ssh)
    [[ "${AUDIT_SSH_SUCCESS:-}" == yes ]] || exit 255
    if [[ "$*" == *'bash -se'* ]]; then
      cat >/dev/null
      [[ "${FAIL_STAGE:-}" != remote ]] || exit 35
    elif [[ "$*" == *'mktemp -d /tmp/autoshop-inventory-'* ]]; then
      printf '%s\n' "$AUDIT_TRANSFER_DIR"
    elif [[ "$*" == *'tar --no-same-owner'* ]]; then
      cat > "$AUDIT_TRANSFER_ARCHIVE"
      [[ "${FAIL_STAGE:-}" != transfer ]] || exit 39
    elif [[ "$*" == *'artisan app:create-admin-user'* ]]; then
      [[ "${FAIL_STAGE:-}" != admin ]] || exit 36
    fi ;;
esac
'''

class DeployTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(prefix='sw-deploy-test-')
        self.addCleanup(self.tmp.cleanup)
        self.dir = Path(self.tmp.name)
        self.bin = self.dir/'bin'
        self.bin.mkdir()
        for name in ['php','composer','npm','node','git','curl','ssh']:
            p=self.bin/name
            p.write_text(MOCK)
            p.chmod(0o755)
        self.app=self.dir/'app'
        self.app.mkdir()
        (self.app/'.git').mkdir()
        (self.app/'vendor').mkdir()
        (self.app/'vendor/autoload.php').touch()
        (self.app/'.env').write_text('APP_KEY=base64:TEST_ONLY\n')
        (self.app/'.env.example').write_text('APP_KEY=\n')
        (self.app/'package.json').write_text('{}')
        (self.app/'package-lock.json').write_text('{}')
        (self.dir/'sha').write_text('a'*40+'\n')
        self.transfer=self.dir/'input'
        (self.transfer/'car/large').mkdir(parents=True)
        for name in ['record.json', 'manifest.json', 'info.txt', 'description.txt', '.DS_Store', 'original.jpg', 'video.mp4', 'temp.tmp']:
            (self.transfer/'car'/name).write_text('fixture')
        (self.transfer/'car/large/001.webp').write_bytes(b'webp')
        self.trace=self.dir/'trace'
        self.env={**os.environ, 'PATH':str(self.bin)+os.pathsep+os.environ['PATH'],
            'AUDIT_TRACE':str(self.trace), 'AUDIT_SHA':str(self.dir/'sha'),
            'DEPLOY_TARGET_SHA':SHA, 'DEPLOY_APP_DIR':str(self.app),
            'DEPLOY_DB_NAME':'audit','DEPLOY_DB_USER':'audit','DEPLOY_PHP_VERSION':'8.3','DEPLOY_DOMAIN':'example.test','DEPLOY_GIT_URL':'git@github.com:org/repo.git',
            'DEPLOY_QUEUE_WORKER':'true','DEPLOY_ENABLE_TLS':'false','DEPLOY_MODE':'release',
            'DEPLOY_INVENTORY_REMOTE_SOURCE':str(self.transfer),'DEPLOY_INVENTORY_SOURCE':str(self.transfer),
            'AUDIT_TRANSFER_DIR':'/tmp/autoshop-inventory-audit123', 'AUDIT_TRANSFER_ARCHIVE':str(self.dir/'transfer.tar'),
            'AUDIT_FINGERPRINT':'c'*64, 'DEPLOY_SOURCE_FINGERPRINT':'c'*64}

    def run_remote(self, stage='', mode='release', no_op=False, seed=False):
        if no_op:
            (self.dir/'sha').write_text(SHA+'\n')
        script=f'''source {ROOT / 'deployment/remote.sh'}
preflight() {{ PHP={self.bin/'php'}; PHP_FPM=php-test-fpm; SITE_ID=audit; }}
root() {{ printf 'root %s\\n' "$*" >> "$AUDIT_TRACE"; }}
set_permissions() {{ :; }}
configure_nginx() {{ printf 'nginx routing\\n' >> "$AUDIT_TRACE"; }}
bootstrap() {{ printf 'bootstrap\\n' >> "$AUDIT_TRACE"; }}
clone_if_missing() {{ test -d "$DEPLOY_APP_DIR/.git"; }}
configure_background_services() {{ printf 'background services\\n' >> "$AUDIT_TRACE"; }}
configure_tls() {{ :; }}
main
'''
        return subprocess.run(['bash','-c',script],env={**self.env,'FAIL_STAGE':stage,'DEPLOY_MODE':mode,'DEPLOY_RUN_SEED':str(seed).lower()},text=True,capture_output=True)

    def test_update_and_noop(self):
        for no_op in [False,True]:
            result=self.run_remote(no_op=no_op)
            self.assertEqual(result.returncode,0,result.stderr)
            text=self.trace.read_text()
            self.assertIn('php artisan app:integrations:check',text)
            self.assertIn('php artisan queue:restart',text)
            self.assertIn('php artisan up',text)
            self.assertIn('/up',text)
            self.assertIn('php artisan inventory:storage-check --repair',text)
            self.assertNotIn('inventory:seed-production', text)
            self.assertNotIn('db:seed', text)
            self.assertNotIn('create-admin-user', text)
            self.assertEqual((self.app/'storage/app/deploy-previous-sha').read_text().strip(), 'a'*40)
            if no_op:
                self.assertNotIn('git pull', text)
            self.trace.unlink()

    def test_initial_then_repeated_initial_preserves_env(self):
        for _ in range(2):
            result=self.run_remote(mode='initial')
            self.assertEqual(result.returncode,0,result.stderr)
            self.assertEqual((self.app/'.env').read_text(),'APP_KEY=base64:TEST_ONLY\n')
        self.assertEqual(self.trace.read_text().count('bootstrap\n'),2)

    def test_failures_propagate(self):
        for stage in ['git','composer','npm','migration','meta','storage','seed','health']:
            with self.subTest(stage=stage):
                result=self.run_remote(stage=stage,seed=stage == 'seed')
                self.assertNotEqual(result.returncode,0)
                self.assertNotIn('Done:',result.stdout)
                if stage == 'health':
                    self.assertIn('php artisan down --retry=60', self.trace.read_text())
                if stage not in ['health','git','seed']:

                    self.assertNotIn('php artisan up',self.trace.read_text())
                self.trace.unlink()

    def test_remote_wrong_branch_fails_before_fetch(self):
        self.env['AUDIT_BRANCH']='dev'
        result=self.run_remote()
        self.assertNotEqual(result.returncode,0)
        self.assertIn('Server must already be on main',result.stderr)
        self.assertNotIn('git fetch',self.trace.read_text())

    def test_missing_env(self):
        (self.app/'.env').unlink()
        result=self.run_remote()
        self.assertNotEqual(result.returncode,0)
        self.assertIn('Production .env missing',result.stderr)

    def test_release_retry_after_identity_failure_preserves_previous_sha_env_and_uploads(self):
        env_before = (self.app/'.env').read_bytes()
        uploads = self.app/'storage/app/public'
        uploads.mkdir(parents=True)
        image = uploads/'customer-upload.webp'
        image.write_bytes(b'existing customer image')
        first = self.run_remote(stage='meta', seed=True)
        self.assertNotEqual(first.returncode, 0)
        failed_trace = self.trace.read_text()
        self.assertNotIn('artisan migrate --force', failed_trace)
        self.assertNotIn('inventory:seed-production', failed_trace)
        self.assertNotIn('artisan up', failed_trace)
        previous = self.app/'storage/app/deploy-previous-sha'
        self.assertEqual(previous.read_text().strip(), 'a'*40)
        self.trace.unlink()
        retry = self.run_remote(seed=True)
        self.assertEqual(retry.returncode, 0, retry.stderr)
        self.assertEqual(previous.read_text().strip(), 'a'*40)
        self.assertEqual((self.app/'.env').read_bytes(), env_before)
        self.assertEqual(image.read_bytes(), b'existing customer image')
        text = self.trace.read_text()
        self.assertIn('artisan up', text)
        self.assertIn('artisan inventory:replace --source=', text)
        for forbidden in ['bootstrap', 'key:generate', 'migrate:fresh', 'db:wipe', 'db:seed', 'reset --hard', 'migrate:rollback', 'certbot']:
            self.assertNotIn(forbidden, text)

    def make_local(self):
        local=self.dir/'local'
        local.mkdir()
        shutil.copy(ROOT/'deploy',local/'deploy')
        (local/'deployment').mkdir()
        shutil.copy(ROOT/'deployment/remote.sh',local/'deployment/remote.sh')
        (local/'key').touch()
        (local/'.env.deploy').write_text(f'''DEPLOY_HOST=example.test
DEPLOY_SSH_USER=deployer
DEPLOY_SSH_KEY={local/'key'}
DEPLOY_GIT_SSH_KEY=/home/deployer/.ssh/repo_key
DEPLOY_DOMAIN=kennysfriendlyauto.com
DEPLOY_APP_DIR=/var/www/kennysfriendlyauto.com
DEPLOY_GIT_URL=git@github.com:org/repo.git
DEPLOY_DB_NAME=audit
DEPLOY_DB_USER=audit
DEPLOY_ENABLE_TLS=false
''')
        (local/'.git').mkdir()
        return local

    def test_copied_previous_dealership_target_stops_before_ssh(self):
        local = self.make_local()
        config = local/'.env.deploy'
        config.write_text(config.read_text().replace('DEPLOY_DOMAIN=kennysfriendlyauto.com', 'DEPLOY_DOMAIN=selectivewheelspa.com'))
        result = self.run_local(local, ['check'])
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('only to kennysfriendlyauto.com', result.stderr)
        self.assertFalse(self.trace.exists())

    def test_copied_previous_repository_stops_before_ssh(self):
        local = self.make_local()
        config = local/'.env.deploy'
        config.write_text(config.read_text().replace('git@github.com:org/repo.git', 'git@github.com:org/selectivewheelspa.git'))
        result = self.run_local(local, ['check'])
        self.assertNotEqual(result.returncode, 0)
        self.assertIn('dedicated Kenny repository', result.stderr)
        self.assertFalse(self.trace.exists())

    def run_local(self, local, args, terminal=False, extra=None):
        env={**self.env,**(extra or {})}
        command=['bash',str(local/'deploy'),*args]
        if not terminal:
            return subprocess.run(command,env=env,text=True,capture_output=True,timeout=10)
        master,slave=pty.openpty()
        try:
            proc=subprocess.Popen(command,env=env,stdin=slave,stdout=slave,stderr=subprocess.PIPE,text=True)
            os.close(slave)
            slave=None
            _,stderr=proc.communicate(timeout=10)
            output=b''
            while True:
                try:
                    chunk=os.read(master,4096)
                except OSError:
                    break
                if not chunk:
                    break
                output+=chunk
            return subprocess.CompletedProcess(command,proc.returncode,output.decode(),stderr)
        finally:
            os.close(master)
            if slave is not None:
                os.close(slave)

    def test_local_ssh_failure_uses_strict_known_hosts(self):
        local=self.make_local()
        result=subprocess.run(['bash',str(local/'deploy'),'check'],env=self.env,text=True,capture_output=True)
        self.assertNotEqual(result.returncode,0)
        self.assertIn('StrictHostKeyChecking=yes',self.trace.read_text())
        self.assertIn('ForwardAgent=no',self.trace.read_text())
        for extra,expected in [({'AUDIT_BRANCH':'dev'},'Deployment requires the main branch'), ({'AUDIT_DIRTY':'yes'},'Working tree is not clean')]:
            self.trace.unlink()
            result=subprocess.run(['bash',str(local/'deploy')],env={**self.env,**extra},text=True,capture_output=True)
            self.assertNotEqual(result.returncode,0)
            self.assertIn(expected,result.stderr)
            self.assertNotIn('git fetch',self.trace.read_text())

    def test_seed_order_and_repeated_initial_with_seed(self):
        for mode in ['release','initial','initial']:
            result=self.run_remote(mode=mode,seed=True)
            self.assertEqual(result.returncode,0,result.stderr)
            text=self.trace.read_text()
            stages=['artisan migrate --force','artisan inventory:storage-check --repair','--dry-run --json','--allow-production --confirm-plan=', 'artisan inventory:storage-check\n','artisan optimize','artisan up','curl']
            offsets=[text.index(stage) for stage in stages]
            self.assertEqual(offsets,sorted(offsets))
            self.assertNotIn('db:seed',text)
            self.assertIn('/inventory/test-car', text)
            self.assertIn('/storage/vehicles/inventory-releases/', text)
            self.trace.unlink()

    def test_transfer_allowlist_and_input_failures(self):
        import tarfile
        local=self.make_local()
        result=self.run_local(local,['--seed'],extra={'AUDIT_SSH_SUCCESS':'yes'})
        self.assertEqual(result.returncode,0,result.stderr)
        with tarfile.open(self.dir/'transfer.tar') as archive:
            names=archive.getnames()
        self.assertEqual(sorted(names), ['car/description.txt','car/info.txt','car/large/001.webp','car/manifest.json','car/record.json'])
        self.trace.unlink()
        for stage in ['input','transfer']:
            result=self.run_local(local,['--seed'],extra={'AUDIT_SSH_SUCCESS':'yes','FAIL_STAGE':stage})
            self.assertNotEqual(result.returncode,0)
            text=self.trace.read_text()
            self.assertNotIn('bash -se',text)
            self.assertNotIn('--confirm-plan=',text)
            self.trace.unlink()

    def test_remote_invalid_plan_checksum_and_import_failure_preserve_catalogue_and_restore_up(self):
        for stage in ['preflight','checksum','seed']:
            result=self.run_remote(stage=stage,seed=True)
            self.assertNotEqual(result.returncode,0,(stage,result.stdout,result.stderr))
            text=self.trace.read_text()
            self.assertIn('artisan up',text)
            self.assertNotIn('Done:',result.stdout)
            if stage != 'seed':
                self.assertNotIn('--allow-production --confirm-plan=',text)
            self.trace.unlink()

    def test_seed_http_smoke_failure_restores_snapshot_and_always_restores_up(self):
        for stage in ['health', 'recovery']:
            result=self.run_remote(stage=stage, seed=True)
            self.assertNotEqual(result.returncode,0,(stage,result.stderr))
            text=self.trace.read_text()
            self.assertIn('artisan inventory:restore --backup=',text)
            self.assertIn('artisan up',text)
            self.assertNotIn('Done:',result.stdout)
            if stage == 'health':
                self.assertIn('inventory:restore --backup=/tmp/mock-inventory-backup --allow-production --confirm-plan=',text)
            self.trace.unlink()

    def test_argument_validation_and_non_tty_admin_fail_before_deploy(self):
        local=self.make_local()
        for args in [['--unknown'],['check','--seed'],['check','--admin'],['--seed','--seed'],['initial','release'],['--admin'],['initial','--seed','--admin']]:
            result=self.run_local(local,args)
            self.assertNotEqual(result.returncode,0,args)
            self.assertFalse(self.trace.exists(),args)
        result=self.run_local(local,['--help'])
        self.assertEqual(result.returncode,0)
        self.assertIn('initial --seed --admin',result.stdout)
        self.assertIn('interactive terminal',result.stdout)
        rejected=self.run_local(local,['--password=DO-NOT-PRINT-THIS-VALUE'])
        self.assertNotEqual(rejected.returncode,0)
        self.assertNotIn('DO-NOT-PRINT-THIS-VALUE',rejected.stdout+rejected.stderr)

    def test_all_supported_modes_flags_and_admin_use_separate_tty_ssh(self):
        local=self.make_local()
        for args in [[],['release'],['--seed'],['--admin'],['--seed','--admin'],['initial','--seed','--admin'],['--initial','--seed'],['init','--admin']]:
            result=self.run_local(local,args,terminal='--admin' in args,extra={'AUDIT_SSH_SUCCESS':'yes'})
            self.assertEqual(result.returncode,0,(args,result.stderr))
            text=self.trace.read_text()
            self.assertIn('DEPLOY_RUN_SEED='+str('--seed' in args).lower(),text)
            admin_lines=[line for line in text.splitlines() if 'artisan app:create-admin-user' in line]
            self.assertEqual(len(admin_lines),int('--admin' in args))
            if admin_lines:
                self.assertIn(' -tt ',admin_lines[0])
                self.assertNotIn('bash -se',admin_lines[0])
                self.assertNotIn('--password',admin_lines[0])
                self.assertLess(text.index('bash -se'),text.index('artisan app:create-admin-user'))
            self.trace.unlink()

    def test_failed_deploy_never_starts_admin_and_failed_admin_reports_partial_success(self):
        local=self.make_local()
        for stage in ['remote','admin']:
            result=self.run_local(local,['--seed','--admin'],terminal=True,extra={'AUDIT_SSH_SUCCESS':'yes','FAIL_STAGE':stage})
            self.assertNotEqual(result.returncode,0)
            text=self.trace.read_text()
            if stage == 'remote':
                self.assertNotIn('artisan app:create-admin-user',text)
            else:
                self.assertIn('Deployment and health checks succeeded, but admin creation failed',result.stderr)
            self.assertNotIn('Deployment completed:',result.stdout)
            self.trace.unlink()


    def test_nginx_generation_preserves_tls_and_routes_capi_and_robots(self):
        sites=self.dir/'nginx'
        (sites/'available').mkdir(parents=True)
        (sites/'enabled').mkdir()
        remote=(ROOT/'deployment/remote.sh').read_text().replace('/etc/nginx/sites-available/',str(sites/'available')+'/').replace('/etc/nginx/sites-enabled/',str(sites/'enabled')+'/')
        script=self.dir/'remote-test.sh'
        script.write_text(remote)
        shell=f'''source {script}
root() {{
  case "$1" in
    nginx|systemctl) return 0 ;;
    test|grep|cp|python3|tee|ln) "$@" ;;
    *) exit 99 ;;
  esac
}}
DEPLOY_PHP_VERSION=8.5
DEPLOY_ENABLE_WWW=false
configure_nginx
'''
        result=subprocess.run(['bash','-c',shell],env=self.env,text=True,capture_output=True)
        self.assertEqual(result.returncode,0,result.stderr)
        config=sites/'available/example.test'
        text=config.read_text()
        self.assertIn('location = /capi.php',text)
        self.assertIn('client_max_body_size 4k;',text)
        self.assertIn('location = /robots.txt { try_files $uri /index.php?$query_string;',text)
        self.assertIn('php8.5-fpm.sock',text)
        self.assertIn('fastcgi_buffer_size 16k;',text)
        self.assertIn('fastcgi_buffers 8 16k;',text)
        self.assertIn('fastcgi_busy_buffers_size 32k;',text)
        self.assertIn('location ^~ /vehicles-source/ { return 404; }',text)
        legacy=text.replace('    location = /capi.php {\n        client_max_body_size 4k;\n        try_files /__laravel_only__ /index.php?$query_string;\n    }\n','')
        legacy+='\n# TLS SETTINGS KEEP\n'
        for directive in ['fastcgi_buffer_size 16k;', 'fastcgi_buffers 8 16k;', 'fastcgi_busy_buffers_size 32k;', 'location ^~ /vehicles-source/ { return 404; }']:
            legacy=legacy.replace(directive,'')
        config.write_text(legacy)
        for _ in range(2):
            result=subprocess.run(['bash','-c',shell],env=self.env,text=True,capture_output=True)
            self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('# TLS SETTINGS KEEP',config.read_text())
        self.assertEqual(config.read_text().count('location = /capi.php'),1)
        self.assertEqual(config.read_text().count('fastcgi_buffer_size 16k;'),1)
        self.assertEqual(config.read_text().count('fastcgi_buffers 8 16k;'),1)
        self.assertEqual(config.read_text().count('fastcgi_busy_buffers_size 32k;'),1)
        self.assertEqual(config.read_text().count('location ^~ /vehicles-source/'),1)
        # An old 4k response-header buffer must be raised; an unsafe direct PHP
        # receipt handler must be replaced with the protected Laravel route.
        upgraded=config.read_text()
        config.write_text(upgraded.replace('fastcgi_buffer_size 16k;', 'fastcgi_buffer_size 4k;')
            .replace('try_files /__laravel_only__ /index.php?$query_string;', 'try_files $uri =404;'))
        result=subprocess.run(['bash','-c',shell],env=self.env,text=True,capture_output=True)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('fastcgi_buffer_size 16k;',config.read_text())
        self.assertIn('try_files /__laravel_only__ /index.php?$query_string;',config.read_text())
        config.write_text(config.read_text().replace('fastcgi_buffer_size 16k;', 'fastcgi_buffer_size 32k;'))
        result=subprocess.run(['bash','-c',shell],env=self.env,text=True,capture_output=True)
        self.assertEqual(result.returncode,0,result.stderr)
        self.assertIn('fastcgi_buffer_size 32k;',config.read_text())

    def test_source_does_not_execute_and_stdin_entrypoint_works(self):
        result=subprocess.run(['bash','-c',f'source {ROOT / "deployment/remote.sh"}'],env=self.env,capture_output=True)
        self.assertEqual(result.returncode,0)
        # Running via SSH stdin must invoke preflight, not silently source the functions.
        result=subprocess.run(['bash','-se'],input=(ROOT/'deployment/remote.sh').read_text(),env={**self.env,'DEPLOY_TARGET_SHA':'invalid'},text=True,capture_output=True)
        self.assertNotEqual(result.returncode,0)
        self.assertIn('Invalid commit hash',result.stderr)

    def test_permissions_grant_both_deployment_and_fpm_users_only_on_runtime_directories(self):
        shell=f'''source {ROOT / 'deployment/remote.sh'}
root() {{ printf 'root %s\\n' "$*" >> "$AUDIT_TRACE"; }}
set_permissions
'''
        result=subprocess.run(['bash','-c',shell],env=self.env,text=True,capture_output=True)
        self.assertEqual(result.returncode,0,result.stderr)
        text=self.trace.read_text()
        user=pwd.getpwuid(os.getuid()).pw_name
        self.assertIn(f'setfacl -R -m u:www-data:rwX,u:{user}:rwX {self.app}/storage {self.app}/bootstrap/cache',text)
        self.assertIn(f'setfacl -R -d -m u:www-data:rwX,u:{user}:rwX',text)
        self.assertNotIn('777',text)
        self.assertEqual((self.app/'.env').stat().st_mode & 0o777,0o640)

if __name__=='__main__':
    unittest.main(verbosity=2)
