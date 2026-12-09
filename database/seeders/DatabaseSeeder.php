<?php

namespace Database\Seeders;

use App\Models\KnowledgeBase;
use App\Models\Setting;
use App\Models\User;
use App\Services\Chatbot\KnowledgeBaseImporter;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $adminEmail = env('ADMIN_EMAIL', 'admin@example.com');
        $adminPassword = env('ADMIN_PASSWORD');

        if (filled($adminPassword)) {
            User::updateOrCreate(
                ['email' => $adminEmail],
                ['name' => env('ADMIN_NAME', 'Admin'), 'password' => $adminPassword],
            );
        } elseif ($this->command !== null) {
            $this->command->warn('Akun admin tidak dibuat oleh seeder. Atur ADMIN_PASSWORD atau jalankan php artisan chatbot:create-admin '.$adminEmail);
        }

        Setting::webhookSecret();

        $csv = base_path('eastasouth_institute_chatbot_knowledge_base_v2.csv');

        if (KnowledgeBase::count() === 0 && is_file($csv)) {
            app(KnowledgeBaseImporter::class)->import($csv);
        }
    }
}
