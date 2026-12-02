<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Booklist;
use App\Models\ClassLevel;
use App\Models\Listing;
use App\Models\NotificationPreference;
use App\Models\School;
use App\Models\Subject;
use App\Models\Textbook;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedReferenceData();
        $this->seedUsers();
        $this->seedCatalogueAndListings();
    }

    private function seedReferenceData(): void
    {
        foreach ([
            'Mathematics', 'English Language', 'Basic Science', 'Social Studies',
            'Basic Technology', 'Civic Education', 'Quantitative Reasoning', 'Verbal Reasoning',
        ] as $subject) {
            Subject::query()->updateOrCreate(['name' => $subject], ['slug' => Str::slug($subject)]);
        }

        foreach ([
            'Primary 1' => 1, 'Primary 2' => 2, 'Primary 3' => 3, 'Primary 4' => 4,
            'Primary 5' => 5, 'Primary 6' => 6, 'JSS 1' => 7, 'JSS 2' => 8,
            'JSS 3' => 9, 'SSS 1' => 10,
        ] as $name => $order) {
            ClassLevel::query()->updateOrCreate(['name' => $name], ['sort_order' => $order]);
        }

        AcademicSession::query()->updateOrCreate(
            ['name' => '2026 / 2027 Session'],
            ['starts_on' => '2026-09-01', 'ends_on' => '2027-07-15', 'is_current' => true]
        );

        AcademicSession::query()->updateOrCreate(
            ['name' => '2025 / 2026 Session'],
            ['starts_on' => '2025-09-01', 'ends_on' => '2026-07-15', 'is_current' => false]
        );

        foreach ([
            // Ijebu-Ode, Ogun State
            ['His Place Model College', 'Ijebu Ode', 'Ogun'],
            ['Overcomer Group of Schools', 'Ijebu Ode', 'Ogun'],
            ['Vanguard Academy', 'Ijebu Ode', 'Ogun'],
            ['Christ the King Catholic College', 'Ijebu Ode', 'Ogun'],
            ['Adeola Odutola College', 'Ijebu Ode', 'Ogun'],
            ['Anglican Girls Grammar School', 'Ijebu Ode', 'Ogun'],
            ['Ansar-Ud-Deen High School', 'Ijebu Ode', 'Ogun'],
            ['Christ Church High School', 'Ijebu Ode', 'Ogun'],
            ['Elshaddai Model College', 'Ijebu Ode', 'Ogun'],
            ['Excellent Achievers College', 'Ijebu Ode', 'Ogun'],
            ['Floret Academy', 'Ijebu Ode', 'Ogun'],
            ['Golden Gait Model College', 'Ijebu Ode', 'Ogun'],
            ['Government Science and Technical College', 'Ijebu Ode', 'Ogun'],
            ['Ijebu Muslim College', 'Ijebu Ode', 'Ogun'],
            ['Ijebu Ode Grammar School', 'Ijebu Ode', 'Ogun'],
            ['Muslim Girls High School', 'Ijebu Ode', 'Ogun'],
            ['Our Lady of Apostles Secondary School', 'Ijebu Ode', 'Ogun'],
            ['Sanni Luba College', 'Ijebu Ode', 'Ogun'],
            ['TASUED Secondary School', 'Ijebu Ode', 'Ogun'],
            ['Varsity Children Grammar School', 'Ijebu Ode', 'Ogun'],
            ['Shining Light Group of Schools', 'Ilese-Ijebu', 'Ogun'],
            ['Molusi College', 'Ijebu Igbo', 'Ogun'],
            ['Ijebu Igbo Girls Grammar School', 'Ijebu Igbo', 'Ogun'],
            ['Abusi Edumare Academy', 'Ijebu Igbo', 'Ogun'],
            ['Mayflower School', 'Ikenne', 'Ogun'],

            // Demo schools referenced by the seeded users, children and listings
            ['Greenwood Primary School', 'Ijebu Ode', 'Ogun'],
            ['Corona Primary School', 'Lekki', 'Lagos'],
            ['Sacred Heart College', 'Abeokuta', 'Ogun'],

            // Lagos State
            ['American International School of Lagos', 'Victoria Island', 'Lagos'],
            ['British International School Lagos', 'Victoria Island', 'Lagos'],
            ['Kings College', 'Lagos Island', 'Lagos'],
            ['Queens College', 'Yaba', 'Lagos'],
            ['Igbobi College', 'Yaba', 'Lagos'],
            ['CMS Grammar School', 'Bariga', 'Lagos'],
            ['St Gregorys College', 'Ikoyi', 'Lagos'],
            ['Holy Child College', 'Ikoyi', 'Lagos'],
            ['Grange School', 'Ikeja', 'Lagos'],
            ['Chrisland High School', 'Ikeja', 'Lagos'],
            ['Avi-Cenna International School', 'Ikeja', 'Lagos'],
            ['Vivian Fowler Memorial College', 'Ikeja', 'Lagos'],
            ['Dowen College', 'Lekki', 'Lagos'],
            ['Meadow Hall School', 'Lekki', 'Lagos'],
            ['Lekki British International School', 'Lekki', 'Lagos'],
            ['Greensprings School', 'Lekki', 'Lagos'],
            ['Childrens International School', 'Lekki', 'Lagos'],
            ['Whitesands School', 'Lekki', 'Lagos'],
            ['Atlantic Hall', 'Epe', 'Lagos'],
            ['Federal Government College Ijanikin', 'Ijanikin', 'Lagos'],
            ['Federal Science and Technical College Yaba', 'Yaba', 'Lagos'],
            ['Methodist Girls High School', 'Yaba', 'Lagos'],
            ['St Finbarrs College', 'Akoka', 'Lagos'],
            ['Lagos Baptist Academy', 'Obanikoro', 'Lagos'],
            ['Dansol High School', 'Ikeja', 'Lagos'],
        ] as [$name, $city, $state]) {
            School::query()->updateOrCreate(
                ['name' => $name],
                [
                    'slug' => Str::slug($name),
                    'city' => $city,
                    'state' => $state,
                ]
            );
        }
    }

    private function seedUsers(): void
    {
        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@bookloop.test'],
            [
                'name' => 'BookLoop Admin',
                'handle' => '@admin',
                'password' => Hash::make('password'),
                'city' => 'Ijebu Ode',
                'is_admin' => true,
                'email_verified_at' => now(),
            ]
        );

        $buyer = User::query()->updateOrCreate(
            ['email' => 'chukwudi@bookloop.test'],
            [
                'name' => 'Chukwudi Nwafor',
                'handle' => '@chukwudi34',
                'password' => Hash::make('password'),
                'phone' => '08031234567',
                'city' => 'Ijebu Ode',
                'school_id' => School::query()->where('name', 'Greenwood Primary School')->value('id'),
                'wallet_balance_kobo' => 500_000,
                'email_verified_at' => now(),
            ]
        );

        foreach ([$admin, $buyer] as $user) {
            NotificationPreference::query()->updateOrCreate(['user_id' => $user->id]);
        }

        $buyer->children()->updateOrCreate(
            ['name' => 'Kamsi Nwafor'],
            [
                'school_id' => School::query()->where('name', 'Greenwood Primary School')->value('id'),
                'class_level_id' => ClassLevel::query()->where('name', 'Primary 5')->value('id'),
                'academic_session_id' => AcademicSession::query()->where('is_current', true)->value('id'),
            ]
        );

        foreach ([
            ['Mrs. Adeola', 'adeola@bookloop.test', '@adeola_books', 'Ijebu Ode', 'Greenwood Primary School', 'Usually replies in 10 mins'],
            ['Mr. Tunde Bakare', 'tunde@bookloop.test', '@tundebakare', 'Lagos', 'Corona Primary School', 'Usually replies in 15 mins'],
            ['Mrs. Zainab Musa', 'zainab@bookloop.test', '@zainab_m', 'Abeokuta', 'Sacred Heart College', 'Usually replies in 25 mins'],
        ] as [$name, $email, $handle, $city, $school, $response]) {
            User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'handle' => $handle,
                    'password' => Hash::make('password'),
                    'city' => $city,
                    'school_id' => School::query()->where('name', $school)->value('id'),
                    'is_verified_seller' => true,
                    'response_time_label' => $response,
                    'email_verified_at' => now(),
                ]
            );
        }
    }

    private function seedCatalogueAndListings(): void
    {
        $books = [
            ['Mathematics Primary 5', 'Ngozi Adebayo & Team', 'Evans Modular Primary Series', 'Revised NERDC Edition', '978-978-026-412-9', 'Mathematics', 'Primary 5', 'mathematics-primary-5.jpg', 2500, 4000, 'adeola@bookloop.test', 'Greenwood Primary School', 'Ijebu Ode', 'Used', 'Good Condition', 'Clean, gently used Primary 5 Mathematics textbook used for one academic session. All pages intact, protective cover applied.', true],
            ['English Language Primary 5', 'O. A. Taiwo & L. Ojo', 'New Millennium Series', '4th Edition', '978-978-145-882-1', 'English Language', 'Primary 5', 'english-primary-5.png', 2500, 3800, 'adeola@bookloop.test', 'Greenwood Primary School', 'Ijebu Ode', 'Like New', 'Like New Condition', 'Comprehensive Primary 5 English Language reader and comprehension workbook. Very neat interior with zero ink marks.', true],
            ['Basic Science Primary 5', 'STAN Primary Panel', 'STAN Primary Series', '2025 Curriculum Edition', '978-978-311-009-4', 'Basic Science', 'Primary 5', 'basic-science-primary-5.png', 2000, 3500, 'tunde@bookloop.test', 'Corona Primary School', 'Lagos', 'Used', 'Good Condition', 'Colourful STAN Basic Science textbook with clear diagrams, experiments and revision questions.', true],
            ['Social Studies Primary 5', 'C. U. Eze & F. Okonkwo', 'Civic & Heritage Press', '3rd Edition', '978-978-402-118-2', 'Social Studies', 'Primary 5', 'social-studies-primary-5.png', 1800, 3000, 'zainab@bookloop.test', 'Sacred Heart College', 'Abeokuta', 'Good', 'Good Condition', 'Social Studies textbook covering community, culture and civic responsibility.', false],
            ['Mathematics Primary 6', 'Ngozi Adebayo & Team', 'Evans Modular Primary Series', 'Revised NERDC Edition', '978-978-026-413-6', 'Mathematics', 'Primary 6', 'mathematics-primary-6.png', 2600, 4200, 'adeola@bookloop.test', 'Greenwood Primary School', 'Ijebu Ode', 'Like New', 'Like New Condition', 'Primary 6 Mathematics textbook in excellent condition, no writing inside.', true],
            ['English Language JSS 1', 'O. A. Taiwo', 'New Millennium Series', '4th Edition', '978-978-145-890-6', 'English Language', 'JSS 1', 'english-jss-1.png', 2200, 3600, 'tunde@bookloop.test', 'Corona Primary School', 'Lagos', 'Good', 'Good Condition', 'JSS 1 English Language coursebook with comprehension and grammar exercises.', false],
            ['Basic Technology JSS 2', 'A. O. Balogun', 'TechLearn Publishers', '2nd Edition', '978-978-555-221-0', 'Basic Technology', 'JSS 2', 'basic-tech-jss-2.png', 2100, 3400, 'zainab@bookloop.test', 'Sacred Heart College', 'Abeokuta', 'Used', 'Fair Condition', 'Basic Technology JSS 2 textbook, cover slightly worn but all pages present.', false],
            ['Civic Education Primary 5', 'B. A. Ojo', 'Civic & Heritage Press', '1st Edition', '978-978-402-210-3', 'Civic Education', 'Primary 5', 'civic-education-primary-5.png', 1500, 2500, 'zainab@bookloop.test', 'Sacred Heart College', 'Abeokuta', 'New', 'New Condition', 'Brand new Civic Education textbook, never used.', false],
        ];

        $sessionId = AcademicSession::query()->where('is_current', true)->value('id');
        $booklistItems = [];

        foreach ($books as [$title, $author, $publisher, $edition, $isbn, $subject, $classLevel, $image, $price, $original, $sellerEmail, $school, $city, $condition, $detail, $description, $featured]) {
            $textbook = Textbook::query()->updateOrCreate(
                ['isbn' => $isbn],
                [
                    'title' => $title,
                    'author' => $author,
                    'publisher' => $publisher,
                    'edition' => $edition,
                    'subject_id' => Subject::query()->where('name', $subject)->value('id'),
                    'class_level_id' => ClassLevel::query()->where('name', $classLevel)->value('id'),
                    'cover_path' => $this->copyAsset($image, 'textbooks'),
                    'new_price_kobo' => $original * 100,
                    'description' => $description,
                ]
            );

            $seller = User::query()->where('email', $sellerEmail)->firstOrFail();

            $listing = Listing::query()->updateOrCreate(
                ['textbook_id' => $textbook->id, 'seller_id' => $seller->id],
                [
                    'title' => $title,
                    'author' => $author,
                    'publisher' => $publisher,
                    'edition' => $edition,
                    'isbn' => $isbn,
                    'subject_id' => $textbook->subject_id,
                    'class_level_id' => $textbook->class_level_id,
                    'school_id' => School::query()->where('name', $school)->value('id'),
                    'city' => $city,
                    'condition' => $condition,
                    'condition_detail' => $detail,
                    'listing_mode' => 'sale',
                    'price_kobo' => $price * 100,
                    'original_price_kobo' => $original * 100,
                    'description' => $description,
                    'quantity' => 1,
                    'status' => 'available',
                    'featured' => $featured,
                ]
            );

            if ($listing->images()->count() === 0) {
                $path = $this->copyAsset($image, 'listings');

                if ($path !== null) {
                    $listing->images()->create(['path' => $path, 'sort_order' => 0]);
                }
            }

            if ($classLevel === 'Primary 5') {
                $booklistItems[] = $textbook->id;
            }
        }

        $greenwood = School::query()->where('name', 'Greenwood Primary School')->firstOrFail();
        $primaryFive = ClassLevel::query()->where('name', 'Primary 5')->firstOrFail();

        $booklist = Booklist::query()->updateOrCreate(
            ['school_id' => $greenwood->id, 'class_level_id' => $primaryFive->id, 'academic_session_id' => $sessionId],
            ['name' => 'Greenwood Primary 5 Booklist']
        );

        foreach ($booklistItems as $textbookId) {
            $booklist->items()->updateOrCreate(['textbook_id' => $textbookId], ['is_required' => true]);
        }
    }

    /**
     * Copy a bundled frontend image into API storage so URLs are served by the backend.
     */
    private function copyAsset(string $file, string $directory): ?string
    {
        $source = base_path('../public/assets/books/'.$file);
        $target = $directory.'/'.$file;

        if (! File::exists($source)) {
            return null;
        }

        if (! Storage::disk('public')->exists($target)) {
            Storage::disk('public')->put($target, File::get($source));
        }

        return $target;
    }
}
