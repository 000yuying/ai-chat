<?php

declare(strict_types=1);

namespace App\Security;

final class PiiMaskingService
{
    /** @var array<string, string> */
    private const PATTERNS = [
        '/[A-Z][12]\d{8}/' => '[身分證]',
        '/09\d{8}|\d{4}[- ]\d{3}[- ]\d{3}/' => '[手機]',
        '/\d{4}[- ]?\d{4}[- ]?\d{4}[- ]?\d{4}/' => '[信用卡]',
        '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/' => '[Email]',
        '/\d{4}[-\/]\d{2}[-\/]\d{2}/' => '[生日]',
        '/[A-Z]{1,2}\d{7,9}/' => '[護照]',
        // 中文姓名：「我叫／我是／本人／姓名：」後接 2-4 個中文字
        '/(?:我叫|我是|本人|姓名[：:])(\s*[\x{4e00}-\x{9fff}]{2,4})/u' => '我叫[姓名]',
    ];

    /** 遮蔽後可能出現的 placeholder token。 */
    private const PLACEHOLDERS = ['[身分證]', '[手機]', '[信用卡]', '[Email]', '[生日]', '[護照]', '[姓名]'];

    #[\NoDiscard]
    public function mask(string $text): string
    {
        return preg_replace(
            array_keys(self::PATTERNS),
            array_values(self::PATTERNS),
            $text,
        ) ?? $text;
    }

    /**
     * 產生用於 RAG 檢索／意圖判斷的「乾淨」query。
     *
     * 夾帶 PII 的問句（如「我的 email 是 [Email]，請推薦台北飯店」）會因 PII 雜訊
     * 拉低向量相似度而誤落入「超出範疇」。此方法丟掉含 PII placeholder 的子句，
     * 只保留真正的問句；若全數子句都含 PII（如單句問法），則退回僅移除 placeholder。
     *
     * @param  string  $masked  已經過 mask() 的字串
     */
    #[\NoDiscard]
    public function stripForRetrieval(string $masked): string
    {
        $clauses = preg_split('/[，,。；;！!？?\n]+/u', $masked, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $kept = array_filter($clauses, function (string $clause): bool {
            foreach (self::PLACEHOLDERS as $placeholder) {
                if (str_contains($clause, $placeholder)) {
                    return false;
                }
            }

            return trim($clause) !== '';
        });

        if ($kept !== []) {
            return trim(implode('。', $kept));
        }

        // 全部子句都含 PII：退回僅移除 placeholder 與「我叫」前綴。
        return trim(str_replace(array_merge(['我叫'], self::PLACEHOLDERS), '', $masked));
    }
}
