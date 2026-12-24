<?php

namespace Tests\Feature;

use App\Models\SavedDesign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RawPayloadTest extends TestCase
{
    use RefreshDatabase;

    private function send(string $body): TestResponse
    {
        $this->actingAs(User::factory()->create());

        return $this->call('POST', '/api/v1/designs', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $body);
    }

    private function sendPayload(string $payload): TestResponse
    {
        return $this->send('{"displayName":"x","payloadV3":'.$payload.'}');
    }

    public function test_surrounding_spaces_in_ids_are_kept(): void
    {
        $payload = str_replace('instance-charm-starter', ' charm ', json_encode($this->starterDesign()));

        $this->sendPayload($payload)->assertStatus(201);
        $this->assertEquals(json_decode($payload), SavedDesign::sole()->payload_v3);
        $this->assertSame(' charm ', SavedDesign::sole()->payload_v3->instances[5]->id);
    }

    public function test_rotation_values_survive_the_round_trip(): void
    {
        $payload = $this->starterDesign();
        $payload->attachments[4]->rotationOffset = [0.1, 1.0e-7, -0.30000000000000004, 0.9486832980505138];

        $this->sendPayload(json_encode($payload))->assertStatus(201);
        $this->assertSame($payload->attachments[4]->rotationOffset, SavedDesign::sole()->payload_v3->attachments[4]->rotationOffset);
    }

    public function test_objects_are_not_accepted_as_lists(): void
    {
        $payload = $this->starterDesign();
        $payload->instances = [$payload->instances[0]];
        $payload->attachments = [];
        $json = json_encode($payload);

        $this->sendPayload(str_replace('"attachments":[]', '"attachments":{}', $json))
            ->assertStatus(422)->assertJsonPath('error.code', 'DESIGN_SCHEMA_INVALID');
        $this->sendPayload($json)->assertStatus(201);
    }

    public function test_null_bytes_are_a_validation_error_not_a_crash(): void
    {
        $this->sendPayload(str_replace('instance-charm-starter', 'a\u0000b', json_encode($this->starterDesign())))
            ->assertStatus(422)->assertJsonPath('error.code', 'DESIGN_SCHEMA_INVALID');
    }

    public function test_malformed_and_oversized_bodies(): void
    {
        $this->send('{"displayName":')->assertStatus(400)->assertJsonPath('error.code', 'INVALID_JSON');
        $this->send('[]')->assertStatus(422);
        $this->send('{"a":"'.str_repeat('x', 512 * 1024).'"}')->assertStatus(413)->assertJsonPath('error.code', 'PAYLOAD_TOO_LARGE');
    }
}
