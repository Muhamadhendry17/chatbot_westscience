<?php

namespace App\Console\Commands;

use App\Services\Chatbot\KnowledgeBaseImporter;
use Illuminate\Console\Command;

class ImportKnowledgeBase extends Command
{
    protected $signature = 'kb:import {path? : Lokasi file CSV} {--fresh : Hapus semua entri knowledge base lebih dulu}';

    protected $description = 'Impor knowledge base chatbot dari file CSV Eastasouth';

    public function handle(KnowledgeBaseImporter $importer): int
    {
        $path = (string) ($this->argument('path') ?: base_path('eastasouth_institute_chatbot_knowledge_base_v4.csv'));

        try {
            $count = $importer->import($path, (bool) $this->option('fresh'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("{$count} entri knowledge base berhasil diimpor dari {$path}.");

        return self::SUCCESS;
    }
}
