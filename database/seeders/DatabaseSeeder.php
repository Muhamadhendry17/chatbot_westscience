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
        User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@example.com')],
            ['name' => env('ADMIN_NAME', 'Admin'), 'password' => env('ADMIN_PASSWORD', 'ganti-password-ini')],
        );

        Setting::webhookSecret();

        $csv = base_path('eastasouth_institute_chatbot_knowledge_base_v2.csv');

        if (KnowledgeBase::count() === 0 && is_file($csv)) {
            app(KnowledgeBaseImporter::class)->import($csv);
        }
    }
}
