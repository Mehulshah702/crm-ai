<?php

namespace Database\Seeders;

use App\Models\Contact;
use App\Models\ContactCompany;
use App\Models\ContactCompanyEmail;
use App\Models\ContactCompanyPhone;
use App\Models\ContactType;
use App\Models\Source;
use App\Models\Transport;
use App\Models\User;
use Illuminate\Database\Seeder;
use Faker\Factory as Faker;

class ContactSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create();
        $user = User::where('email', 'admin@gamil.com')->first();
        if (!$user) {
            $user = User::first();
        }
        $adminId = $user->admin_id ?? $user->id;
        $userId = $user->id;

        // Seed Sources
        $sources = ['Google', 'Facebook', 'LinkedIn', 'Reference', 'Self', 'Walking'];
        $sourceIds = [];
        foreach ($sources as $name) {
            $source = Source::updateOrCreate(
                ['name' => $name, 'admin_id' => $adminId],
                ['created_by' => $userId]
            );
            $sourceIds[] = $source->id;
        }

        // Seed Contact Types
        $contactTypes = ['Customer', 'Vendor', 'Partner', 'Lead', 'Prospect'];
        $contactTypeIds = [];
        foreach ($contactTypes as $name) {
            $contactType = ContactType::updateOrCreate(
                ['name' => $name, 'admin_id' => $adminId],
                ['created_by' => $userId]
            );
            $contactTypeIds[] = $contactType->id;
        }

        // Seed Transports
        $transports = ['Road', 'Rail', 'Air', 'Sea'];
        $transportIds = [];
        foreach ($transports as $name) {
            $transport = Transport::updateOrCreate(
                ['name' => $name, 'admin_id' => $adminId],
                ['created_by' => $userId]
            );
            $transportIds[] = $transport->id;
        }

        for ($i = 0; $i < 20; $i++) {
            $contact = Contact::create([
                'name'            => $faker->name,
                'pan_no'          => $faker->regexify('[A-Z]{5}[0-9]{4}[A-Z]{1}'),
                'adhaar_no'       => $faker->numerify('############'),
                'source_id'       => $faker->randomElement($sourceIds),
                'contact_type_id' => $faker->randomElement($contactTypeIds),
                'address'         => $faker->streetAddress,
                'city'            => $faker->city,
                'taluka'          => $faker->city, // faker doesn't have taluka, using city
                'district'        => $faker->city, // using city for district
                'state'           => $faker->state,
                'country'         => 'India',
                'zip_code'        => $faker->postcode,
                'transport_id'    => $faker->randomElement($transportIds),
                'destination'     => $faker->city,
                'admin_id'        => $adminId,
                'created_by'      => $userId,
            ]);

            // Seed Contact Phones (direct)
            for ($p = 0; $p < $faker->numberBetween(1, 2); $p++) {
                ContactCompanyPhone::create([
                    'contact_id' => $contact->id,
                    'company_id' => null,
                    'phone'      => $faker->phoneNumber,
                    'type'       => $faker->randomElement(['Personal', 'Work', 'Other']),
                ]);
            }

            // Seed Contact Emails (direct)
            for ($e = 0; $e < $faker->numberBetween(1, 2); $e++) {
                ContactCompanyEmail::create([
                    'contact_id' => $contact->id,
                    'company_id' => null,
                    'email'      => $faker->unique()->safeEmail,
                    'type'       => $faker->randomElement(['Personal', 'Work', 'Other']),
                ]);
            }

            // Seed 1-2 companies per contact
            for ($c = 0; $c < $faker->numberBetween(1, 2); $c++) {
                $company = ContactCompany::create([
                    'contact_id' => $contact->id,
                    'name'       => $faker->company,
                    'address'    => $faker->address,
                    'city'       => $faker->city,
                    'state'      => $faker->state,
                    'country'    => 'India',
                    'zip_code'   => $faker->postcode,
                    'gst_no'     => $faker->regexify('[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}'),
                ]);

                // Seed Company Email
                ContactCompanyEmail::create([
                    'contact_id' => $contact->id,
                    'company_id' => $company->id,
                    'email'      => $faker->unique()->safeEmail,
                    'type'       => 'Work',
                ]);

                // Seed Company Phone
                ContactCompanyPhone::create([
                    'contact_id' => $contact->id,
                    'company_id' => $company->id,
                    'phone'      => $faker->phoneNumber,
                    'type'       => 'Work',
                ]);
            }
        }
    }
}
