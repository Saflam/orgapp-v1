<?php

namespace Modules\Banners\Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Modules\Banners\Http\Requests\StoreBannerRequest;
use Tests\TestCase;

class BannerLinkValidationTest extends TestCase
{
    private function validate(array $data): \Illuminate\Contracts\Validation\Validator
    {
        $request = StoreBannerRequest::create('/api/v1/manage/banners', 'POST', $data);
        $request->setContainer(app());

        return Validator::make($data, $request->rules());
    }

    public function test_internal_site_relative_link_is_valid(): void
    {
        $validator = $this->validate([
            'title' => 'Upcoming event',
            'summary' => 'A short description',
            'link_type' => 'internal',
            'link_url' => '/organization/events/12',
            'visibility' => 'public',
        ]);

        $this->assertTrue($validator->passes(), json_encode($validator->errors()->all()));
    }

    public function test_protocol_relative_internal_link_is_rejected(): void
    {
        $validator = $this->validate([
            'title' => 'External redirect attempt',
            'link_type' => 'internal',
            'link_url' => '//example.com/path',
            'visibility' => 'public',
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('link_url', $validator->errors()->toArray());
    }

    public function test_external_link_requires_https(): void
    {
        $validator = $this->validate([
            'title' => 'External page',
            'link_type' => 'external',
            'link_url' => 'http://example.com',
            'visibility' => 'public',
        ]);

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('link_url', $validator->errors()->toArray());
    }
}
