<?php

namespace Database\Seeders;

use App\Models\NewsPost;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        foreach ([
            'about' => 'Caring Haven Uganda is a community built on care, faith, and hope. Through encouragement and practical support, we seek to bring light, comfort, and opportunity to the people we serve.',
            'contact_email' => '',
            'contact_phone' => '',
            'live_title' => 'Caring Haven TV',
            'live_iframe_url' => '',
            'live_hls_url' => '',
            'live_schedule' => '',
            'counselling_packages' => json_encode(config('haven.counselling.packages', [])),
        ] as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => $value]);
        }

        Project::query()->whereIn('slug', [
            'school-sponsorship',
            'menstrual-hygiene',
            'clean-water',
            'community-health',
        ])->update(['status' => 'draft']);

        $projects = [
            ['title' => 'Deep Church Community Church', 'slug' => 'deep-church-community-church', 'category' => 'Construction', 'summary' => 'A community construction project completed in partnership with Deep Water Church.', 'image' => '/images/caringhaven/DSC_0883-scaled.jpg'],
            ['title' => 'FEED ME PROJECT', 'slug' => 'feed-me-project', 'category' => 'Community Support', 'summary' => 'Providing food and practical support to people and families facing hardship.', 'image' => '/images/feed.jpg'],
            ['title' => 'Feed The Streets', 'slug' => 'feed-the-streets', 'category' => 'Community Support', 'summary' => 'A compassionate campaign providing warm meals, care, and hope to people living on the streets.', 'image' => '/images/community-30.jpg'],
            ['title' => 'School Sponsorship Programs', 'slug' => 'school-sponsorship-programs', 'category' => 'Education', 'summary' => 'Helping children continue their education with the support and supplies they need.', 'image' => '/images/caringhaven/chu-14.jpg'],
            ['title' => 'Menstrual Hygiene Campaigns', 'slug' => 'kampala-capital-city-authority', 'category' => 'Health & Dignity', 'summary' => 'Supporting girls with menstrual health information and the supplies they need to stay in school.', 'image' => '/images/hygiene.jpg'],
            ['title' => 'Back to School', 'slug' => 'back-to-school', 'category' => 'Education', 'summary' => 'Encouraging learners to return to school with the confidence and resources to succeed.', 'image' => '/images/caringhaven/chu-6.jpg'],
            ['title' => 'Caring Haven Orphanage', 'slug' => 'caring-haven-orphanage', 'category' => 'Child Care', 'summary' => 'Providing a safe, loving home for vulnerable and abandoned children, with care and access to education.', 'image' => '/images/caringhaven/chu-5.jpg'],
            ['title' => 'Community Farm & Agricultural Training', 'slug' => 'community-farm-agricultural-training', 'category' => 'Livelihoods', 'summary' => 'Promoting food security and self-reliance by teaching modern farming skills.', 'image' => '/images/caringhaven/chu-18.jpg'],
            ['title' => 'Youth Sports & Recreation Center', 'slug' => 'youth-sports-recreation-center', 'category' => 'Youth Development', 'summary' => 'Giving young people a safe space to play, learn teamwork, and develop their talents.', 'image' => '/images/caringhaven/DSC_0918-scaled.jpg'],
            ['title' => 'School Project', 'slug' => 'school-project', 'category' => 'Education', 'summary' => 'Providing children with a safe place to learn, grow, and dream by building classrooms and creating access to quality education.', 'image' => '/images/school.jpg'],
            ['title' => 'Community Hospital', 'slug' => 'community-hospital', 'category' => 'Health', 'summary' => 'Bringing essential healthcare closer to families through treatment, safe maternity care, and life-saving services.', 'image' => '/images/caringhaven/chu-19.jpg'],
            ['title' => 'Clean Water Boreholes & Wells', 'slug' => 'clean-water-boreholes-wells', 'category' => 'Water & Sanitation', 'summary' => 'Providing safe and reliable drinking water by drilling boreholes and wells for communities.', 'image' => '/images/caringhaven/borehole_1024x1024.webp'],
        ];

        foreach ($projects as $project) {
            Project::updateOrCreate(['slug' => $project['slug']], $project + ['status' => 'published']);
        }

        NewsPost::query()->whereIn('slug', [
            'soft-skills-training-kalungu',
            'leaders-unite-for-health',
            'catch-up-lessons',
            'clean-water-changes-everything',
            'girls-stay-in-school',
            'community-health-workers-trained',
        ])->update(['published_at' => null]);

        $stories = [
            ['title' => 'Soft Skills Training Offers Hope to Out-of-School Adolescents in Kalungu District', 'slug' => 'soft-skills-training-offers-hope-to-out-of-school-adolescents-in-kalungu-district', 'category' => 'Community', 'excerpt' => 'For many young people in Kalungu District, life has been shaped by challenges. A practical learning space is helping adolescents build confidence and new pathways for the future.', 'image' => '/images/caringhaven/DSC_0107.jpg', 'published_at' => '2025-11-12'],
            ['title' => 'Leaders Unite for Triple Elimination of HIV, Hepatitis B, and Syphilis', 'slug' => 'leaders-unite-for-triple-elimination-of-hiv-hepatitis-b-and-syphilis', 'category' => 'Health', 'excerpt' => 'A call to action for a healthier generation across Africa brings local leaders and health partners together.', 'image' => '/images/caringhaven/chu-26.jpg', 'published_at' => '2025-11-11'],
            ['title' => 'Thanks to Catch-Up Lessons, I Can Read and Write', 'slug' => 'thanks-to-catch-up-lessons-i-can-read-and-write', 'category' => 'Education', 'excerpt' => 'Catch-up lessons are helping children strengthen foundational skills and rediscover the joy of learning.', 'image' => '/images/caringhaven/chu-5.jpg', 'published_at' => '2025-11-11'],
            ['title' => 'Empowering Youth Voices at the National Children’s Dialogue on Climate', 'slug' => 'empowering-youth-voices-at-the-national-childrens-dialogue-on-climate', 'category' => 'Youth', 'excerpt' => 'Caring Haven Uganda joined partners and young people to bring children’s voices into the climate conversation.', 'image' => '/images/caringhaven/20250531_182236-scaled.jpg', 'published_at' => '2025-11-10'],
            ['title' => 'Restoring Hope and Economic Stability in the Wake of Mpox', 'slug' => 'restoring-hope-and-economic-stability-in-the-wake-of-mpox', 'category' => 'Community', 'excerpt' => 'Community support and practical action help families respond to the effects of the Mpox outbreak.', 'image' => '/images/caringhaven/DSC_0883-scaled.jpg', 'published_at' => '2025-11-10'],
            ['title' => 'A Journey to Protect Every Child', 'slug' => 'a-journey-to-protect-every-child', 'category' => 'Child Protection', 'excerpt' => 'Community-led child protection is helping children grow in safer, more supportive environments.', 'image' => '/images/caringhaven/chu-19.jpg', 'published_at' => '2025-11-10'],
        ];

        foreach ($stories as $story) {
            NewsPost::updateOrCreate(['slug' => $story['slug']], $story);
        }

        $this->call([
            DemoContentSeeder::class,
            PodcastPlaylistSeeder::class,
            SecondPodcastPlaylistSeeder::class,
        ]);

        if (env('ADMIN_EMAIL') && env('ADMIN_PASSWORD')) {
            User::updateOrCreate(
                ['email' => env('ADMIN_EMAIL')],
                [
                    'name' => env('ADMIN_NAME', 'Caring Haven Admin'),
                    'password' => Hash::make(env('ADMIN_PASSWORD')),
                    'role' => 'admin',
                ],
            );
        }
    }
}
