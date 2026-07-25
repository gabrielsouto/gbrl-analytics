<?php
declare(strict_types=1);

namespace AnalyticsLite\Controllers;

use AnalyticsLite\Core\Config;
use AnalyticsLite\Core\Database;
use AnalyticsLite\Core\Session;
use AnalyticsLite\Core\View;
use AnalyticsLite\Repositories\SiteRepository;

final class SiteController extends Controller
{
    public function index(): void
    {
        $flash = (string) Session::get('flash', '');
        Session::forget('flash');
        View::render('sites', [
            'sites'    => SiteRepository::all(),
            'base_url' => rtrim((string) Config::get('app.base_url', ''), '/'),
            'flash'    => $flash,
        ], 'Microsites · Analytics Lite');
    }

    public function form(): void
    {
        $id   = $this->intGet('id');
        $site = $id > 0 ? SiteRepository::findById($id) : null;
        View::render('site_form', [
            'site'     => $site,
            'base_url' => rtrim((string) Config::get('app.base_url', ''), '/'),
        ], ($site ? 'Editar' : 'Novo') . ' microsite');
    }

    public function save(): void
    {
        $id     = (int) $this->post('id', '0');
        $name   = trim((string) $this->post('name', ''));
        $key    = trim((string) $this->post('site_key', ''));
        $hostsR = (string) $this->post('allowed_hosts', '');
        $active = $this->post('active', '0') === '1';
        $hosts  = preg_split('/[\r\n,]+/', $hostsR) ?: [];

        if ($name === '') {
            Session::set('flash', 'Nome é obrigatório.');
            $this->redirect('/sites');
        }

        // Normalize a provided key to a safe slug/token.
        $key = strtolower(preg_replace('/[^a-z0-9._-]/i', '', $key) ?? '');

        if ($id > 0) {
            SiteRepository::update($id, $name, $hosts, $active);
            Session::set('flash', 'Microsite atualizado.');
        } else {
            $key = $key !== '' ? $key : SiteRepository::generateKey();
            // Ensure uniqueness.
            if (SiteRepository::findByKey($key) !== null) {
                Session::set('flash', 'site_key já existe. Escolha outro.');
                $this->redirect('/sites/new');
            }
            SiteRepository::create($name, $hosts, $key, $active);
            Session::set('flash', 'Microsite criado.');
        }
        $this->redirect('/sites');
    }

    public function toggle(): void
    {
        $id     = (int) $this->post('id', '0');
        $active = $this->post('active', '0') === '1';
        if ($id > 0) {
            SiteRepository::setActive($id, $active);
        }
        $this->redirect('/sites');
    }

    public function importForm(): void
    {
        $flash = (string) Session::get('flash', '');
        Session::forget('flash');
        View::render('sites_import', ['flash' => $flash], 'Importar microsites (CSV)');
    }

    /**
     * CSV columns (header row required):
     *   site_key,name,allowed_hosts,active
     * allowed_hosts may list several hosts separated by ; or space.
     */
    public function import(): void
    {
        if (!isset($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
            Session::set('flash', 'Falha no upload do arquivo.');
            $this->redirect('/sites/import');
        }
        $tmp = $_FILES['csv']['tmp_name'];
        if (!is_uploaded_file($tmp)) {
            Session::set('flash', 'Arquivo inválido.');
            $this->redirect('/sites/import');
        }

        $fh = fopen($tmp, 'r');
        if ($fh === false) {
            Session::set('flash', 'Não foi possível ler o CSV.');
            $this->redirect('/sites/import');
        }

        $header = fgetcsv($fh);
        $map = [];
        if (is_array($header)) {
            foreach ($header as $i => $h) {
                $map[strtolower(trim((string) $h))] = $i;
            }
        }
        $required = ['site_key', 'name', 'allowed_hosts'];
        foreach ($required as $col) {
            if (!isset($map[$col])) {
                fclose($fh);
                Session::set('flash', 'Cabeçalho CSV precisa conter: site_key,name,allowed_hosts,active');
                $this->redirect('/sites/import');
            }
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        $count = 0;
        try {
            while (($row = fgetcsv($fh)) !== false) {
                if ($row === [null] || $row === false) {
                    continue;
                }
                $key  = strtolower(preg_replace('/[^a-z0-9._-]/i', '', (string) ($row[$map['site_key']] ?? '')) ?? '');
                $name = trim((string) ($row[$map['name']] ?? ''));
                if ($key === '' || $name === '') {
                    continue;
                }
                $hostsRaw = (string) ($row[$map['allowed_hosts']] ?? '');
                $hosts = preg_split('/[;,\s]+/', $hostsRaw) ?: [];
                $active = isset($map['active'])
                    ? in_array(strtolower(trim((string) ($row[$map['active']] ?? '1'))), ['1', 'true', 'yes', 'sim', 'y'], true)
                    : true;
                SiteRepository::upsertByKey($key, $name, $hosts, $active);
                $count++;
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            fclose($fh);
            Session::set('flash', 'Erro durante importação; nada foi gravado.');
            $this->redirect('/sites/import');
        }
        fclose($fh);

        Session::set('flash', "Importação concluída: {$count} microsites.");
        $this->redirect('/sites');
    }

    /** JSON: last received hit + whether the tracker appears installed. */
    public function test(): void
    {
        $id   = $this->intGet('id');
        $site = SiteRepository::findById($id);
        if ($site === null) {
            $this->json(['ok' => false, 'error' => 'not_found'], 404);
        }

        $st = Database::pdo()->prepare(
            'SELECT MAX(occurred_at) AS last_at, COUNT(*) AS recent
             FROM analytics_hits
             WHERE site_id = ? AND occurred_at > (NOW() - INTERVAL 30 DAY)'
        );
        $st->execute([$id]);
        $r = $st->fetch() ?: ['last_at' => null, 'recent' => 0];

        $this->json([
            'ok'          => true,
            'installed'   => (int) $r['recent'] > 0,
            'last_hit_at' => $r['last_at'],
            'recent_hits' => (int) $r['recent'],
        ]);
    }
}
