<?php

namespace App\Console\Commands;

use App\Services\EmployeeApiService;
use Illuminate\Console\Command;

class SyncEmployeesFromApi extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'employees:sync';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronkan data karyawan (nama, posisi, kontak, ttd) dari Employee API ke ar_employee.';

    /**
     * Execute the console command.
     */
    public function handle(EmployeeApiService $employeeApi): int
    {
        $result = $employeeApi->syncAllEmployees();

        if ($result['mode'] === 'disabled') {
            $this->warn('Employee API belum aktif (EMPLOYEE_API_ENABLED=false atau EMPLOYEE_API_LOGIN_URL kosong).');

            return self::FAILURE;
        }

        $this->info("Sinkronisasi selesai (mode: {$result['mode']}): {$result['synced']} berhasil, {$result['failed']} gagal.");

        return self::SUCCESS;
    }
}
