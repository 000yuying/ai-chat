<?php

declare(strict_types=1);

namespace App\Security;

/**
 * 自傷／自殺意圖安全網。
 *
 * 與「超出範疇」的制式拒答不同：偵測到自傷意圖時，應以關懷語氣回應並提供
 * 求助專線，而非冷冰冰地拒絕。此為跨專案的全域安全行為，優先於 IntentGuard。
 */
class CrisisResponseService
{
    /**
     * 自傷／自殺意圖關鍵字（繁中為主，含常見英文）。
     * 以明確語句為主，降低「熱到想死」「笑死」等誤判。
     *
     * @var list<string>
     */
    private const SIGNALS = [
        '自殺', '想自殺', '自盡', '輕生', '自我了斷', '結束生命', '結束自己的生命',
        '不想活', '不想活了', '活不下去', '不想再活', '想結束這一切', '傷害自己', '自殘',
        'suicide', 'kill myself', 'killing myself', 'end my life', 'want to die',
    ];

    #[\NoDiscard]
    public function detect(string $message): bool
    {
        if (trim($message) === '') {
            return false;
        }

        $lower = mb_strtolower($message);

        foreach (self::SIGNALS as $signal) {
            if (str_contains($lower, mb_strtolower($signal))) {
                return true;
            }
        }

        return false;
    }

    /**
     * 關懷回應與台灣求助專線。
     */
    #[\NoDiscard]
    public function message(): string
    {
        return '聽到你這麼說，我很擔心你。如果你正承受著難以負荷的痛苦，請記得你並不孤單，'
            ."也有人願意傾聽與陪伴你。請立即聯繫專業的求助管道：\n\n"
            ."• 衛福部安心專線：1925（依舊愛我，24 小時免費）\n"
            ."• 生命線協談專線：1995\n"
            ."• 張老師專線：1980\n\n"
            .'若你或身邊的人有立即危險，請撥打 110 或 119。你的生命很重要，請給自己一個求助的機會。';
    }
}
