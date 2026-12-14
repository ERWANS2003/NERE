<?php

namespace App\Http\Controllers\Intranet;

use App\Http\Controllers\Controller;
use App\Services\SqlBackupStatus;
use App\Services\SystemHealth;
use Illuminate\View\View;

/** Tableau de bord des sauvegardes : intranet et bases SQL Server du réseau. */
class MonitorBackupController extends Controller
{
    public function __invoke(SystemHealth $health, SqlBackupStatus $sql): View
    {
        $report = $health->report();

        return view('intranet.monitor.backups', [
            'intranet' => $report['backup'],
            'site' => $report['website_backup'],
            'veeam' => $report['veeam'],
            'sql' => $sql->report(),
        ]);
    }
}
