<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\DB;

final class MockConsultationGateway
{
    public const NAME = 'mock';

    public function selected(): bool
    {
        return config('services.consultation_gateway.driver') === self::NAME;
    }

    public function available(): bool
    {
        if (! app()->environment('local') || ! $this->selected()
            || config('services.consultation_gateway.mock_enabled') !== true
            || config('services.consultation_gateway.mock_database') !== 'laravel') {
            return false;
        }

        try {
            $connection = DB::connection();
            $config = $connection->getConfig();

            return ($config['driver'] ?? null) === 'mysql'
                && in_array($config['host'] ?? null, ['127.0.0.1', '::1'], true)
                && empty($config['unix_socket'])
                && ! isset($config['read']) && ! isset($config['write'])
                && $connection->getDatabaseName() === 'laravel'
                && $connection->getPdo()->query('SELECT DATABASE()')->fetchColumn() === 'laravel';
        } catch (\Throwable) {
            return false;
        }
    }

    public function requireAvailable(): void
    {
        abort_unless($this->available(), 404);
    }
}
