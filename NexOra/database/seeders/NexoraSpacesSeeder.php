<?php

namespace Database\Seeders;

use App\Models\MembershipPlan;
use App\Models\Room;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Replaces all workspaces / rooms / images with a clean, organised data set.
 *
 *   php artisan db:seed --class=NexoraSpacesSeeder
 *
 * KEEPS: users.
 * DELETES: workspaces, rooms, room & workspace images, membership plans,
 *          memberships, bookings, payments, reviews (they all depend on the
 *          old rooms/workspaces).
 *
 * Images are saved in an organised structure inside public/:
 *   public/images/spaces/{workspace-slug}/cover.jpg, gallery-2.jpg ...
 *   public/images/spaces/{workspace-slug}/rooms/{room-slug}-1.jpg ...
 * Each picture matches what the room/workspace actually is.
 */
class NexoraSpacesSeeder extends Seeder
{
    /** Images that ship with the project (database/seeders/space-images). */
    private const LOCAL = [
        'lounge-green-sofas', 'lounge-open-view', 'reception-lounge',
        'meeting-round-table', 'workshop-whiteboard', 'open-desks-green',
        'private-office-view', 'training-classroom', 'team-office-shelves',
        'coworking-open-tables', 'boardroom-screen',
    ];

    /** Extra photos downloaded from Unsplash (free licence) on first run. */
    private const UNSPLASH = [
        'loft-meeting'        => '1497366811353-6870744d04b2',
        'studio-lounge'       => '1524758631624-e2822e304c36',
        'boardroom-view'      => '1431540015161-0bf868a2d407',
        'meeting-view'        => '1517502884422-41eaead166d4',
        'lounge-sofas'        => '1505409859467-3a796fd5798e',
        'open-office'         => '1504384308090-c894fdcc538d',
        'hot-desks'           => '1527192491265-7e15c55b1ed2',
        'coworking-view'      => '1564069114553-7215e1ff1890',
        'team-meeting'        => '1542744173-8e7e53415bb0',
        'presentation'        => '1556761175-5973dc0f32e7',
        'event-audience'      => '1540575467063-178a50c2df87',
        'networking-event'    => '1515169067868-5387ec356754',
        'focus-desk'          => '1497215728101-856f4ea42174',
        'plants-office'       => '1604328698692-f76ea9498e76',
        'green-conference'    => '1462826303086-329426d1aef5',
        'bright-office'       => '1577412647305-991150c7d163',
        'glass-offices'       => '1497366754035-f200968a6e72',
        'glass-office'        => '1497366412874-3415097a27e7',
        'tech-office'         => '1606857521015-7f9fcf423740',
        'round-meeting-table' => '1571624436279-b272aff752b5',
        'game-lounge'         => '1572025442646-866d16c84a54',
        'industrial-open'     => '1531973576160-7125cd663d86',
        'private-desk-green'  => '1600494603989-9650cf6ddd3d',
        'conference-glass'    => '1606836591695-4d58a73eba1e',
        'building-exterior'   => '1554469384-e58fac16e23a',
        'coworking-table'     => '1568992687947-868a62a9f521',
        'coworking-open'      => '1559136555-9303baea8ebd',
        'bright-open-office'  => '1600508774634-4e11d34730e2',
    ];

    public function run(): void
    {
        $managers = $this->managers();

        $this->wipeSpaceData();

        foreach ($this->spaces() as $index => $space) {
            $manager = $managers[$index % count($managers)];
            $wsSlug = Str::slug($space['name']);

            $workspace = Workspace::create([
                'manager_id' => $manager->id,
                'name' => $space['name'],
                'location' => $space['location'],
                'description' => $space['description'],
                'facilities' => $space['facilities'],
                'approval_status' => 'approved',
                'is_active' => true,
            ]);

            foreach ($space['images'] as $i => $key) {
                $file = $i === 0 ? 'cover' : 'gallery-' . ($i + 1);

                $workspace->images()->create([
                    'image_path' => $this->image($key, "images/spaces/{$wsSlug}/{$file}.jpg"),
                    'alt_text' => $space['name'] . ($i === 0 ? '' : ' — view ' . ($i + 1)),
                    'is_primary' => $i === 0,
                    'sort_order' => $i,
                ]);
            }

            foreach ($space['rooms'] as $roomData) {
                $roomSlug = Str::slug($roomData['name']);

                $room = Room::create([
                    'workspace_id' => $workspace->id,
                    'name' => $roomData['name'],
                    'room_type' => $roomData['type'],
                    'capacity' => $roomData['capacity'],
                    'hourly_price' => $roomData['price'],
                    'facilities' => $roomData['facilities'],
                    'is_active' => true,
                ]);

                foreach ($roomData['images'] as $i => $key) {
                    $room->images()->create([
                        'image_path' => $this->image($key, "images/spaces/{$wsSlug}/rooms/{$roomSlug}-" . ($i + 1) . '.jpg'),
                        'alt_text' => $roomData['name'] . ' — ' . $roomData['type'],
                        'is_primary' => $i === 0,
                        'sort_order' => $i,
                    ]);
                }
            }

            foreach ($space['plans'] as $plan) {
                MembershipPlan::create([
                    'workspace_id' => $workspace->id,
                    'plan_name' => $plan[0],
                    'duration_type' => $plan[1],
                    'duration_days' => $plan[2],
                    'price' => $plan[3],
                    'description' => $plan[4],
                    'is_active' => true,
                ]);
            }

            $this->command?->info("✓ {$space['name']} (" . count($space['rooms']) . ' rooms)');
        }

        $this->command?->info('Done. Users were kept; spaces, rooms and images were replaced.');
    }

    /** Existing space managers. Creates one only if the database has none. */
    private function managers(): array
    {
        $managers = User::where('role', 'spaceManager')->orderBy('id')->get()->all();

        if (empty($managers)) {
            $managers[] = User::create([
                'name' => 'NexOra Space Manager',
                'email' => 'manager@nexora.test',
                'password' => Hash::make('password'),
                'role' => 'spaceManager',
                'is_active' => true,
                'email_verified_at' => now(),
            ]);

            $this->command?->warn('No space manager found — created manager@nexora.test (password: password).');
        }

        return $managers;
    }

    private function wipeSpaceData(): void
    {
        $tables = [
            'payments', 'bookings', 'memberships', 'membership_plans', 'reviews',
            'room_images', 'rooms', 'workspace_images', 'workspaces',
        ];

        Schema::disableForeignKeyConstraints();

        foreach ($tables as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->truncate();
            }
        }

        Schema::enableForeignKeyConstraints();

        // Remove images from a previous run of this seeder
        File::deleteDirectory(public_path('images/spaces'));
    }

    /**
     * Put the picture for $key at public/$target and return the path to save.
     * Shipped images are copied; Unsplash images are downloaded once and cached.
     * If a download is impossible (offline), the Unsplash URL is stored instead.
     */
    private function image(string $key, string $target): string
    {
        $source = $this->librarySource($key);

        if (!$source) {
            return 'https://images.unsplash.com/photo-' . self::UNSPLASH[$key] . '?auto=format&fit=crop&w=1600&q=80';
        }

        File::ensureDirectoryExists(dirname(public_path($target)));
        File::copy($source, public_path($target));

        return $target;
    }

    /** Local file for $key (downloading it into the cache if needed). */
    /** Keys that could not be downloaded during this run (avoid retrying them). */
    private array $failedDownloads = [];

    private function librarySource(string $key): ?string
    {
        if (in_array($key, self::LOCAL, true)) {
            return database_path("seeders/space-images/{$key}.jpg");
        }

        if (!isset(self::UNSPLASH[$key])) {
            throw new \InvalidArgumentException("Unknown image key: {$key}");
        }

        if (isset($this->failedDownloads[$key])) {
            return null;
        }

        $cache = storage_path("app/space-images/{$key}.jpg");

        if (File::exists($cache) && File::size($cache) > 10000) {
            return $cache;
        }

        $url = 'https://images.unsplash.com/photo-' . self::UNSPLASH[$key] . '?auto=format&fit=crop&w=1600&h=1067&q=80';

        foreach ([true, false] as $verifySsl) {
            try {
                $response = Http::timeout(30)
                    ->withOptions(['verify' => $verifySsl])
                    ->get($url);

                if ($response->successful() && strlen($response->body()) > 10000) {
                    File::ensureDirectoryExists(dirname($cache));
                    File::put($cache, $response->body());

                    return $cache;
                }
            } catch (\Throwable $e) {
                // try again without SSL verification (XAMPP often lacks a CA bundle)
            }
        }

        $this->failedDownloads[$key] = true;
        $this->command?->warn("Could not download '{$key}', the online image URL will be used instead.");

        return null;
    }

    /** The new data set. */
    private function spaces(): array
    {
        $basic = ['Wi-Fi', 'Air conditioning', 'Power outlets'];

        return [
            [
                'name' => 'The Green Hub',
                'location' => 'Abdali Boulevard, Amman',
                'description' => 'A calm, plant-filled coworking space in the heart of Abdali. Bright lounges, open desks and private meeting rooms for freelancers, startups and remote teams.',
                'facilities' => ['Wi-Fi', 'Meeting rooms', 'Private offices', 'Coffee bar', 'Printing', 'Air conditioning', 'Wheelchair access'],
                'images' => ['lounge-green-sofas', 'coworking-open-tables', 'coworking-view'],
                'rooms' => [
                    ['name' => 'Olive Meeting Room', 'type' => 'Meeting room', 'capacity' => 6, 'price' => 12,
                        'facilities' => [...$basic, 'Display screen', 'Whiteboard'],
                        'images' => ['meeting-round-table', 'round-meeting-table']],
                    ['name' => 'Cedar Boardroom', 'type' => 'Boardroom', 'capacity' => 12, 'price' => 30,
                        'facilities' => [...$basic, 'Display screen', 'Video conferencing'],
                        'images' => ['boardroom-screen', 'green-conference']],
                    ['name' => 'Open Desk Zone', 'type' => 'Hot desk', 'capacity' => 20, 'price' => 4,
                        'facilities' => $basic,
                        'images' => ['open-desks-green', 'coworking-open-tables']],
                    ['name' => 'Focus Pod', 'type' => 'Private office', 'capacity' => 2, 'price' => 8,
                        'facilities' => [...$basic, 'Whiteboard'],
                        'images' => ['focus-desk', 'glass-office']],
                ],
                'plans' => [
                    ['Green Hub Weekly Pass', 'weekly', 7, 25, 'Unlimited bookings of every room in The Green Hub for 7 days.'],
                    ['Green Hub Monthly', 'monthly', 30, 80, 'Unlimited bookings of every room in The Green Hub for 30 days.'],
                ],
            ],
            [
                'name' => 'Skyline Offices',
                'location' => 'Abdul Hameed Sharaf St, Shmeisani, Amman',
                'description' => 'Professional serviced offices with city views in Shmeisani — ideal for client meetings, executive teams and board sessions.',
                'facilities' => ['Wi-Fi', 'Meeting rooms', 'Private offices', 'Parking', 'Printing', 'Air conditioning'],
                'images' => ['bright-office', 'boardroom-view', 'glass-offices'],
                'rooms' => [
                    ['name' => 'Executive Suite', 'type' => 'Private office', 'capacity' => 4, 'price' => 18,
                        'facilities' => [...$basic, 'Display screen'],
                        'images' => ['private-office-view', 'glass-offices']],
                    ['name' => 'Skyline Boardroom', 'type' => 'Boardroom', 'capacity' => 14, 'price' => 35,
                        'facilities' => [...$basic, 'Display screen', 'Video conferencing', 'Whiteboard'],
                        'images' => ['boardroom-view', 'meeting-view']],
                    ['name' => 'Team Office', 'type' => 'Team office', 'capacity' => 8, 'price' => 22,
                        'facilities' => [...$basic, 'Whiteboard'],
                        'images' => ['team-office-shelves', 'plants-office']],
                ],
                'plans' => [
                    ['Skyline Monthly', 'monthly', 30, 120, 'Book any Skyline office or boardroom as often as you need for 30 days.'],
                ],
            ],
            [
                'name' => 'Rainbow Street Studio',
                'location' => 'Rainbow Street, Jabal Amman',
                'description' => 'A creative studio on Rainbow Street with relaxed lounges and brainstorm rooms for designers, makers and small creative teams.',
                'facilities' => ['Wi-Fi', 'Meeting rooms', 'Coffee bar', 'Air conditioning'],
                'images' => ['studio-lounge', 'lounge-sofas', 'reception-lounge'],
                'rooms' => [
                    ['name' => 'Creative Lounge', 'type' => 'Lounge', 'capacity' => 10, 'price' => 10,
                        'facilities' => $basic,
                        'images' => ['reception-lounge', 'lounge-sofas']],
                    ['name' => 'Brainstorm Room', 'type' => 'Workshop room', 'capacity' => 10, 'price' => 15,
                        'facilities' => [...$basic, 'Whiteboard', 'Projector'],
                        'images' => ['workshop-whiteboard', 'team-meeting']],
                    ['name' => 'Studio Hot Desks', 'type' => 'Hot desk', 'capacity' => 12, 'price' => 5,
                        'facilities' => $basic,
                        'images' => ['hot-desks', 'industrial-open']],
                ],
                'plans' => [
                    ['Studio Weekly', 'weekly', 7, 20, 'Use every room in Rainbow Street Studio for 7 days.'],
                    ['Studio Monthly', 'monthly', 30, 65, 'Use every room in Rainbow Street Studio for 30 days.'],
                ],
            ],
            [
                'name' => 'Khalda Learning Center',
                'location' => 'Wasfi Al-Tal St, Khalda, Amman',
                'description' => 'Training halls and event spaces in Khalda, fully equipped for courses, workshops, talks and community events.',
                'facilities' => ['Wi-Fi', 'Meeting rooms', 'Parking', 'Coffee bar', 'Air conditioning', 'Wheelchair access'],
                'images' => ['training-classroom', 'presentation', 'networking-event'],
                'rooms' => [
                    ['name' => 'Training Hall A', 'type' => 'Training room', 'capacity' => 30, 'price' => 40,
                        'facilities' => [...$basic, 'Projector', 'Whiteboard'],
                        'images' => ['training-classroom', 'presentation']],
                    ['name' => 'Event Hall', 'type' => 'Event space', 'capacity' => 80, 'price' => 75,
                        'facilities' => [...$basic, 'Projector', 'Display screen', 'Wheelchair access'],
                        'images' => ['event-audience', 'networking-event']],
                    ['name' => 'Workshop Room', 'type' => 'Workshop room', 'capacity' => 12, 'price' => 16,
                        'facilities' => [...$basic, 'Whiteboard', 'Display screen'],
                        'images' => ['team-meeting', 'conference-glass']],
                ],
                'plans' => [
                    ['Trainer Monthly', 'monthly', 30, 150, 'Book any training or workshop room in Khalda Learning Center for 30 days.'],
                ],
            ],
            [
                'name' => 'Sweifieh Business Center',
                'location' => 'Wakalat Street, Sweifieh, Amman',
                'description' => 'A modern business center on Wakalat Street with private offices, glass meeting rooms and an open workspace for growing teams.',
                'facilities' => ['Wi-Fi', 'Meeting rooms', 'Private offices', 'Parking', 'Printing', 'Air conditioning'],
                'images' => ['building-exterior', 'open-office', 'bright-open-office'],
                'rooms' => [
                    ['name' => 'Glass Meeting Room', 'type' => 'Meeting room', 'capacity' => 8, 'price' => 14,
                        'facilities' => [...$basic, 'Display screen', 'Video conferencing'],
                        'images' => ['conference-glass', 'meeting-view']],
                    ['name' => 'Private Office 101', 'type' => 'Private office', 'capacity' => 3, 'price' => 12,
                        'facilities' => [...$basic, 'Whiteboard'],
                        'images' => ['private-desk-green', 'glass-office']],
                    ['name' => 'Open Workspace', 'type' => 'Hot desk', 'capacity' => 25, 'price' => 5,
                        'facilities' => $basic,
                        'images' => ['open-office', 'bright-open-office']],
                    ['name' => 'Developer Room', 'type' => 'Team office', 'capacity' => 6, 'price' => 15,
                        'facilities' => [...$basic, 'Display screen'],
                        'images' => ['tech-office', 'coworking-view']],
                ],
                'plans' => [
                    ['Business Weekly', 'weekly', 7, 30, 'Book any room in Sweifieh Business Center for 7 days.'],
                    ['Business Monthly', 'monthly', 30, 95, 'Book any room in Sweifieh Business Center for 30 days.'],
                ],
            ],
            [
                'name' => 'Weibdeh Loft',
                'location' => 'Paris Circle, Jabal Al-Weibdeh, Amman',
                'description' => 'An industrial loft near Paris Circle with community desks, a social lounge and a big meeting table for creative communities.',
                'facilities' => ['Wi-Fi', 'Meeting rooms', 'Coffee bar', 'Air conditioning'],
                'images' => ['loft-meeting', 'lounge-open-view', 'coworking-open'],
                'rooms' => [
                    ['name' => 'Loft Lounge', 'type' => 'Lounge', 'capacity' => 15, 'price' => 9,
                        'facilities' => $basic,
                        'images' => ['lounge-open-view', 'game-lounge']],
                    ['name' => 'Loft Meeting Table', 'type' => 'Meeting room', 'capacity' => 10, 'price' => 13,
                        'facilities' => [...$basic, 'Display screen', 'Whiteboard'],
                        'images' => ['loft-meeting', 'round-meeting-table']],
                    ['name' => 'Community Desks', 'type' => 'Hot desk', 'capacity' => 18, 'price' => 4,
                        'facilities' => $basic,
                        'images' => ['coworking-table', 'coworking-open']],
                ],
                'plans' => [
                    ['Loft Monthly', 'monthly', 30, 60, 'Use every room in Weibdeh Loft for 30 days.'],
                ],
            ],
        ];
    }
}
