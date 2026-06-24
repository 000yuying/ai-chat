<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use Tests\Concerns\RefreshDatabaseForOwner;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabaseForOwner;

    public function test_document_created_with_uuid_v7_and_metadata_cast(): void
    {
        $doc = Document::factory()->create([
            'title' => 'Handbook',
            'metadata' => ['lang' => 'zh-TW'],
        ]);

        $this->assertSame('7', $doc->id[14]); // UUIDv7 版本碼
        $this->assertIsArray($doc->metadata);
        $this->assertSame('zh-TW', $doc->metadata['lang']);
        $this->assertNotEmpty($doc->source);
    }

    public function test_embedding_dimensions_config_default(): void
    {
        $this->assertSame(1536, config('rag.embedding_dimensions'));
    }
}
