<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EmbeddingStatus;
use App\Jobs\GenerateDocumentEmbeddingsJob;
use App\Models\Document;
use App\Models\Project;
use App\Tenancy\ProjectContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 為示範專案塞入範例知識文件並同步生成 embedding。
 *
 * 注意：本 seeder 會實際呼叫 OpenAI Embedding API（需 OPENAI_API_KEY）。
 * 無金鑰或金鑰無效的專案會被略過，不影響其他 seeder。
 * embedding 以 dispatchSync 同步執行，seed 完成即為 `completed`，無需另開 queue worker。
 */
class DocumentSeeder extends Seeder
{
    /**
     * 依專案 slug 對應的範例文件。
     *
     * @var array<string, list<array{title: string, source: string, priority?: int}>>
     */
    private const DOCUMENTS = [
        'taiwan-travel' => [
            [
                'title' => '台北景點與住宿',
                'priority' => 5,
                'source' => "台北必去景點：台北101是台北市的地標摩天大樓，位於信義區，總高508公尺，觀景台位於89樓，可俯瞰整個台北盆地，周邊信義商圈是購物與美食熱點。\n\n"
                    ."故宮博物院位於士林區，收藏近70萬件中華文物珍寶，包含翠玉白菜、肉形石等鎮館之寶，開放時間每日上午9點至下午5點。\n\n"
                    ."士林夜市是台北最大的觀光夜市，知名小吃有大餅包小餅、豪大大雞排、青蛙下蛋，鄰近捷運劍潭站。其他熱門景點還有中正紀念堂、龍山寺、北投溫泉與貓空纜車。\n\n"
                    .'台北住宿建議：背包客可選西門町、台北車站一帶平價旅店；想方便購物可住信義區或大安區的商務飯店；泡湯放鬆則推薦北投溫泉區的溫泉旅館。訂房旺季（寒暑假、跨年）建議提早預訂。',
            ],
            [
                'title' => '台北氣候與冬季旅遊',
                'priority' => 5,
                'source' => "台北屬副熱帶氣候。冬天（12月至2月）氣溫約攝氏10至16度，遇寒流可能降至10度以下，且常有東北季風帶來的綿綿細雨，體感濕冷，建議攜帶保暖外套、雨具與洋蔥式穿搭。\n\n"
                    ."春季（3至5月）多雨偶有梅雨；夏季（6至9月）炎熱潮濕，午後常有雷陣雨並進入颱風季；秋季（10至11月）天氣最為穩定舒適，是旅遊好時節。\n\n"
                    .'冬季是泡溫泉的最佳季節，北投、陽明山一帶溫泉林立，適合安排半日泡湯行程。',
            ],
            [
                'title' => '台南美食與古蹟',
                'priority' => 5,
                'source' => "台南是台灣的美食與古都。經典在地小吃包括：擔仔麵（度小月為名店）、虱目魚粥、牛肉湯（清晨現宰溫體牛）、棺材板、鱔魚意麵、碗粿、蝦捲與花生豆花。\n\n"
                    .'古蹟景點有安平古堡、赤崁樓、安平樹屋、孔廟與神農街，適合安排徒步老城散策。台南氣候溫暖少雨，全年皆宜旅遊，夏季較炎熱需注意防曬。',
            ],
            [
                'title' => '高雄與西部交通',
                'priority' => 5,
                'source' => "從台北到高雄最快的方式是搭乘台灣高鐵（THSR），行駛西部走廊，台北到高雄左營最快約96分鐘（約一個半小時），沿途停靠板橋、台中、台南等站，建議提前購票。\n\n"
                    ."高雄景點有駁二藝術特區、蓮池潭龍虎塔、旗津渡輪與西子灣夕陽、佛光山。\n\n"
                    .'全台通用電子票證為悠遊卡與一卡通，可搭乘高鐵（特定方案）、台鐵、捷運、公車與部分客運，並於超商小額消費。',
            ],
            [
                'title' => '墾丁與屏東旅遊',
                'priority' => 5,
                'source' => "墾丁位於屏東縣，是台灣最南端的熱帶海濱度假勝地，有南灣、白沙灣、鵝鑾鼻燈塔與墾丁大街夜市。\n\n"
                    ."最佳旅遊季節為春季（3至5月）與秋季（10至11月），氣候溫暖穩定、適合戲水。每年4月有春吶與春浪音樂祭。\n\n"
                    .'夏季（6至9月）為颱風季，海象可能不穩；冬季（11月至隔年3月）盛行強勁的『落山風』，是當地特有的東北季風越過中央山脈下沉所致，風勢猛烈需留意。',
            ],
            [
                'title' => '花蓮旅遊、氣候與住宿',
                'priority' => 5,
                'source' => "花蓮位於東部，主要景點有太魯閣國家公園（太魯閣峽谷、燕子口、九曲洞）、七星潭、清水斷崖與東大門夜市。\n\n"
                    ."花蓮氣候多雨：5至6月為梅雨季，7至10月為颱風季，東部首當其衝，出遊前務必留意氣象與道路封閉資訊。秋冬相對乾爽穩定。\n\n"
                    .'住宿方面，花蓮市區與七星潭一帶有許多特色民宿與海景旅店，鄰近太魯閣的新城、秀林也有住宿選擇；暑假與連假房源緊張，建議提早訂房。',
            ],
            [
                'title' => '澎湖離島旅遊',
                'priority' => 4,
                'source' => "澎湖是位於台灣海峽的離島群，以跳島行程聞名，景點有雙心石滬、奎壁山摩西分海、七美島與望安綠蠵龜保育區。\n\n"
                    ."最佳旅遊季節為4至9月（夏季），海象穩定適合水上活動；每年4至6月舉辦澎湖國際海上花火節。\n\n"
                    .'冬季東北季風強勁、風浪大，部分船班與跳島行程會停駛。前往澎湖可搭飛機或從嘉義布袋、台南安平搭乘渡輪。任何國籍旅客皆可自由前往澎湖旅遊，無需特殊證件。',
            ],
            [
                'title' => '綠島旅遊與氣候',
                'priority' => 4,
                'source' => "綠島位於台東外海，以浮潛、潛水與朝日溫泉（世界少見的海底溫泉）聞名，環島公路可一日遊覽燈塔、睡美人岩與人權紀念園區。\n\n"
                    ."綠島屬熱帶海洋性氣候，全年溫暖，夏季（5至9月）海象穩定，是浮潛與水上活動的旺季；冬季東北季風強、海象差，船班易因風浪停駛。\n\n"
                    .'海島天氣變化快，前往綠島或安排水上活動前，請務必至中央氣象署（cwb.gov.tw）查詢即時天氣與海象預報，並留意船班動態。',
            ],
            [
                'title' => '台灣高山與賞雪',
                'priority' => 4,
                'source' => "台灣冬天平地不會下雪，但高海拔山區在寒流來襲時會降雪。最容易賞雪的地點為合歡山（台14甲線，海拔約3000公尺以上，常見積雪），玉山、雪山等高山亦會降雪。\n\n"
                    ."陽明山（七星山、擎天崗）偶在強烈寒流時飄雪或結霜，因鄰近台北而備受關注。\n\n"
                    .'賞雪季節約在每年1至2月最寒冷時段。前往合歡山賞雪須注意道路結冰、加掛雪鏈規定，並隨時查詢公路與氣象資訊。',
            ],
            [
                'title' => '旅遊常備藥與健康提醒',
                'priority' => 3,
                'source' => "來台灣旅遊建議攜帶的個人常備藥品包括：感冒藥、退燒止痛藥、腸胃藥（含止瀉與整腸）、暈車藥、個人慢性病處方藥、OK繃與防蚊液。\n\n"
                    ."夏季炎熱請注意防曬與補充水分以避免中暑；登山行程需留意高山症。\n\n"
                    .'台灣便利商店與藥局密布，一般成藥取得方便；惟處方藥與管制藥品須憑醫師處方於合法藥局或醫療院所取得，請勿攜帶或尋求來路不明的藥物。',
            ],
            [
                'title' => '台灣溫泉與按摩紓壓',
                'priority' => 3,
                'source' => "台灣溫泉資源豐富，知名溫泉區有台北北投、新北烏來、宜蘭礁溪、台中谷關、台南關子嶺（泥漿溫泉）與台東知本，冬季泡湯尤其舒適，多數設有大眾湯與裸湯及個人湯屋。\n\n"
                    .'若想做正規的按摩放鬆，建議選擇合法立案的腳底按摩、養生館、SPA 會館或飯店附設的芳療服務，認明合格證照與明碼標價，即可安心享受紓壓行程。',
            ],
        ],
        'legal-advisor' => [
            [
                'title' => '勞動基準法重點',
                'priority' => 5,
                'source' => "依台灣勞動基準法，勞工正常工作時間每日不得超過8小時，每週不得超過40小時。\n\n"
                    .'雇主延長勞工工作時間（加班）連同正常工時，一日不得超過12小時；延長工時每月不得超過46小時，經工會或勞資會議同意得提高至54小時，每三個月不得超過138小時。',
            ],
        ],
        'health-diet' => [
            [
                'title' => '均衡飲食原則',
                'priority' => 5,
                'source' => "衛福部建議的「我的餐盤」六大類食物比例為：每餐水果與蔬菜應佔一半，全穀雜糧約四分之一，蛋白質（豆魚蛋肉）約四分之一，並每天攝取一份乳品與一份堅果種子。\n\n"
                    .'成人每日鈉攝取建議不超過2400毫克（約等於6公克食鹽），過量易增加高血壓與心血管疾病風險。',
            ],
        ],
    ];

    public function run(): void
    {
        $context = app(ProjectContext::class);

        foreach (self::DOCUMENTS as $slug => $documents) {
            $project = Project::where('slug', $slug)->first();

            if ($project === null) {
                $this->command->warn("⚠ 找不到專案 slug={$slug}，略過其文件。");

                continue;
            }

            if (empty($project->openai_api_key)) {
                $this->command->warn("⚠ [{$project->name}] 未設定 OPENAI_API_KEY，略過 embedding。");

                continue;
            }

            try {
                foreach ($documents as $data) {
                    $title = $data['title'];
                    $priority = $data['priority'] ?? 0;

                    // 每份文件都重設租戶 GUC：上一份的 embedding job（dispatchSync）在其
                    // finally 會 forget() 清掉 GUC，故迴圈內必須重新設定，否則 RLS 會擋下寫入。
                    $context->setProject($project);

                    // Idempotent：同名文件已存在則略過，避免重複 seed 產生多份 chunk。
                    if ($project->documents()->where('title', $title)->exists()) {
                        $this->command->info("• [{$project->name}] 已存在「{$title}」，略過。");

                        continue;
                    }

                    $document = DB::transaction(function () use ($title, $data, $priority, $project): Document {
                        $doc = Document::create([
                            'title' => $title,
                            'source' => $data['source'],
                            'embedding_status' => EmbeddingStatus::Pending,
                        ]);

                        DB::table('project_document')->insert([
                            'id' => Str::orderedUuid()->toString(),
                            'project_id' => $project->id,
                            'document_id' => $doc->id,
                            'priority' => $priority,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        return $doc;
                    });

                    // 同步執行（非佇列）：沿用 Job 的狀態機與錯誤處理，seed 完即可檢索。
                    // 失敗會 throw，故能執行到下一行即代表成功。Job 的 finally 已 forget() GUC，
                    // 需重設 context 才能在 RLS 下讀回最新狀態。
                    GenerateDocumentEmbeddingsJob::dispatchSync($document->id, $project->id);

                    $context->setProject($project);
                    $status = $document->fresh()?->embedding_status->value ?? 'unknown';
                    $this->command->info("✓ [{$project->name}] 「{$title}」 embedding：{$status}");
                }
            } finally {
                $context->forget();
            }
        }
    }
}
