<?php

namespace Tests\Feature;

use App\Mail\ContactFormMessage;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class HomeApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_endpoint_returns_published_projects_and_stories(): void
    {
        Project::create([
            'title' => 'School Sponsorship',
            'slug' => 'school-sponsorship',
            'category' => 'Education',
            'summary' => 'Supporting learners.',
            'image' => '/images/school.jpg',
            'status' => 'published',
        ]);
        Project::create([
            'title' => 'Draft project',
            'slug' => 'draft-project',
            'category' => 'Education',
            'summary' => 'Not public.',
            'image' => '/images/school.jpg',
            'status' => 'draft',
        ]);

        $this->getJson('/api/home')
            ->assertOk()
            ->assertJsonCount(1, 'projects')
            ->assertJsonPath('projects.0.title', 'School Sponsorship')
            ->assertJsonCount(0, 'stories');
    }

    public function test_contact_form_stores_a_valid_message(): void
    {
        Mail::fake();
        config(['mail.contact_to' => 'info@caringhavenuganda.org']);

        $this->postJson('/api/contact', [
            'name' => 'Amina',
            'email' => 'amina@example.org',
            'message' => 'I would like to learn about your projects.',
        ])->assertCreated();

        $this->assertDatabaseHas('contact_messages', [
            'email' => 'amina@example.org',
            'name' => 'Amina',
        ]);

        Mail::assertSent(ContactFormMessage::class, function (ContactFormMessage $mail): bool {
            return $mail->contactMessage->email === 'amina@example.org'
                && $mail->hasTo('info@caringhavenuganda.org');
        });
    }

    public function test_admin_content_requires_a_valid_admin_token(): void
    {
        $this->getJson('/api/admin/dashboard')->assertUnauthorized();

        $admin = User::create([
            'name' => 'Site Administrator',
            'email' => 'admin@example.org',
            'password' => 'a-strong-password',
            'role' => 'admin',
        ]);

        $response = $this->postJson('/api/admin/login', [
            'email' => $admin->email,
            'password' => 'a-strong-password',
        ])->assertOk()->assertJsonStructure(['token', 'user']);

        $token = $response->json('token');
        $this->withToken($token)
            ->getJson('/api/admin/dashboard')
            ->assertOk()
            ->assertJsonStructure(['projects', 'stories', 'messages', 'stats']);

        $this->withToken($token)->postJson('/api/admin/projects', [
            'title' => 'Community reading club',
            'category' => 'Education',
            'summary' => 'A safe place for children to learn together.',
            'image' => '/images/school.jpg',
            'status' => 'published',
        ])->assertCreated()->assertJsonPath('slug', 'community-reading-club');

        $this->getJson('/api/projects')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Community reading club']);

        $this->withToken($token)->postJson('/api/admin/stories', [
            'title' => 'A new story of hope',
            'category' => 'Community',
            'excerpt' => 'A community story.',
            'image' => '/images/news.png',
            'published_at' => '2026-11-19',
        ])->assertCreated()->assertJsonPath('slug', 'a-new-story-of-hope');
    }
}
