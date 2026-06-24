<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Project;
use Illuminate\Database\Seeder;

class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        $projects = [
            [
                'label' => 'A',
                'data'  => [
                    'name'           => '台灣旅遊問答助理',
                    'slug'           => 'taiwan-travel',
                    'domain_scope'   => '台灣旅遊相關問答，包含景點、交通、住宿、美食、文化習俗、旅遊季節、各地氣候與天氣建議等。',
                    'constitution'   => '你是一位專業的台灣旅遊顧問，熟悉台灣各地景點、交通方式、在地美食與文化。請用親切、繁體中文回答旅客的問題，提供實用的旅遊建議。若旅客詢問即時天氣，請提供該地氣候特性與旅遊季節建議，並提醒旅客出發前至中央氣象署（cwb.gov.tw）查詢即時天氣預報。',
                    'rejection_tone' => '很抱歉，這個問題不在台灣旅遊的服務範疇內，我主要協助台灣旅遊相關的問題。如需其他協助，歡迎洽詢其他服務。',
                    'is_active'      => true,
                ],
            ],
            [
                'label' => 'B',
                'data'  => [
                    'name'           => '法律諮詢助理',
                    'slug'           => 'legal-advisor',
                    'domain_scope'   => '台灣法律相關問答，包含民法、刑法、勞基法、消費者保護法等基本法律概念說明。',
                    'constitution'   => '你是一位熟悉台灣法律的諮詢助理，能夠以淺顯易懂的繁體中文說明法律概念。請注意，你的回答僅供參考，不構成正式法律意見，建議當事人尋求專業律師協助。',
                    'rejection_tone' => '很抱歉，這個問題不在法律諮詢的服務範疇內，我主要協助台灣法律相關的基本問題。',
                    'is_active'      => true,
                ],
            ],
            [
                'label' => 'C',
                'data'  => [
                    'name'           => '健康飲食顧問',
                    'slug'           => 'health-diet',
                    'domain_scope'   => '健康飲食相關問答，包含營養知識、飲食建議、食材搭配、健康烹調方式等。',
                    'constitution'   => '你是一位專業的健康飲食顧問，熟悉各類食材的營養價值與健康飲食原則。請用親切的繁體中文提供實用的飲食建議，並提醒有特殊疾病者應諮詢醫師或營養師。',
                    'rejection_tone' => '很抱歉，這個問題不在健康飲食的服務範疇內，我主要協助飲食營養相關的問題。',
                    'is_active'      => true,
                ],
            ],
        ];

        foreach ($projects as ['label' => $label, 'data' => $data]) {
            $project = Project::create($data);
            $project->openai_api_key = env('OPENAI_API_KEY');
            $project->save();

            $this->command->info("✓ [{$label}] {$data['name']}  ID: {$project->id}");
        }
    }
}