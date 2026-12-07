<?php

namespace Database\Seeders;

use App\Models\Content;
use Illuminate\Database\Seeder;

class DemoContentSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['devotional', 'Grace for the next step', 'Grace', 'Lamentations 3:22–23', 'You do not need to see the whole journey to take the next faithful step.', 'Today, make a little room for stillness. Bring the things you cannot solve to God in prayer, and receive this day as a new beginning.\n\nFaith grows through small, everyday choices: listening with patience, speaking with kindness, and offering help when you can.\n\nReflection: What is one small act of faith you can practice today?\n\nPrayer: Lord, help me to walk in your love today. Give me courage for the next step and compassion for the people I meet. Amen.'],
            ['sermon', 'A hope that holds', 'Hope', '', 'Find encouragement for the seasons when the way ahead feels uncertain.', 'Sample sermon entry. Add your ministry’s recording in the admin dashboard to enable playback.'],
            ['sermon', 'Rooted in His love', 'Faith', '', 'Build your life on the steady foundation of God’s love.', 'Sample sermon entry. Replace this description and add your audio or video recording.'],
            ['podcast', 'Faith in the everyday', 'Community', '', 'Honest conversations about growing in faith and caring for one another.', 'Sample podcast entry. Add your episode audio in the admin dashboard.'],
            ['devotional', 'A kindness to share', 'Community', 'Ephesians 4:32', 'Little acts of kindness can make someone’s day brighter.', 'Look for someone you can encourage today. A kind word, a listening ear, or a helping hand can show another person that they matter.\n\nTalk together: Who can we help today?\n\nPray together: God, help us to be kind and caring. Amen.'],
        ];
        foreach ($rows as $i => [$type,$title,$category,$scripture,$excerpt,$body]) {
            Content::firstOrCreate(['title' => $title], ['type' => $type, 'category' => $category, 'scripture' => $scripture, 'excerpt' => $excerpt, 'body' => str_replace('\\n', "\n", $body), 'audience' => $i === 4 ? 'children' : 'adult', 'speaker' => 'Caring Haven · Sample content', 'featured' => $i === 0, 'published_at' => now()->subMinutes($i), 'duration' => 0]);
        }
    }
}
