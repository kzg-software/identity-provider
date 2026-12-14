<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Repariert eine Datenbank, bei der nach einer Wiederherstellung die Migrationen mit
 * „Table already exists“ scheitern. Das passiert, wenn eine Sicherung aus einer älteren
 * Version eingespielt wurde und Tabellen einer neueren Version liegen geblieben sind.
 * Der Befehl löscht genau diese Tabellen (die offenen Migrationen legen sie neu an)
 * und führt die Migrationen dann aus.
 */
class RepairAfterRestore extends Command
{
    protected $signature = 'db:repair-after-restore {--force : Ohne Rückfrage ausführen}';

    protected $description = 'Löscht Tabellen, die offene Migrationen neu anlegen wollen, und führt die Migrationen aus';

    public function handle(): int
    {
        $preview = new BufferedOutput;
        Artisan::call('migrate', ['--pretend' => true, '--force' => true], $preview);
        $tables = self::createdTables($preview->fetch());

        $clashing = array_values(array_filter($tables, fn (string $table) => Schema::hasTable($table)));

        if ($clashing === []) {
            $this->info('Keine Tabelle steht einer offenen Migration im Weg.');
        } else {
            $this->warn('Diese Tabellen gibt es schon, obwohl eine offene Migration sie anlegen will:');
            foreach ($clashing as $table) {
                $this->line('  - '.$table);
            }
            $this->line('Ihr Inhalt gehört zu einem neueren Stand als die eingespielte Sicherung und wird gelöscht.');

            if (! $this->option('force') && ! $this->confirm('Diese Tabellen löschen und die Migrationen ausführen?')) {
                return self::FAILURE;
            }

            Schema::disableForeignKeyConstraints();
            try {
                foreach ($clashing as $table) {
                    Schema::dropIfExists($table);
                }
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        }

        $this->call('migrate', ['--force' => true]);

        return self::SUCCESS;
    }

    /**
     * Die Tabellennamen aus der Ausgabe von „migrate --pretend“.
     *
     * @return list<string>
     */
    public static function createdTables(string $output): array
    {
        preg_match_all('/create table [`"\[]?([A-Za-z0-9_]+)[`"\]]?/i', $output, $matches);

        return array_values(array_unique($matches[1]));
    }
}
