<?php

namespace Database\Seeders;

use App\Models\BeneficiarySector;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Department;
use Illuminate\Database\Seeder;

/**
 * The fixed lists the app starts from: campuses, their departments, categories and beneficiary sectors.
 * Safe to run again; existing rows are kept.
 */
class ReferenceSeeder extends Seeder
{
    public const CAMPUSES = [
        'Main' => 'Tagbilaran',
        'Balilihan' => 'Balilihan',
        'Bilar' => 'Bilar',
        'Calape' => 'Calape',
        'Candijay' => 'Candijay',
        'Clarin' => 'Clarin',
    ];

    /** Departments (colleges) by campus name, code => name. Calape's codes and CTAS name are provisional (spec 3.4). */
    public const DEPARTMENTS = [
        'Main' => [
            'CEA' => 'College of Engineering and Architecture',
            'CTE' => 'College of Teacher Education',
            'CAS' => 'College of Arts and Sciences',
            'CBM' => 'College of Business and Management',
            'COT' => 'College of Technology',
        ],
        'Balilihan' => [
            'CCIS' => 'College of Computing and Information Sciences',
            'CTAS' => 'College of Technology and Allied Sciences',
            'CCJ' => 'College of Criminal Justice',
        ],
        'Bilar' => [
            'CAS' => 'College of Agricultural Sciences',
            'CBM' => 'College of Business and Management',
            'CTAS' => 'College of Technology and Allied Sciences',
        ],
        'Calape' => [
            'CTE' => 'College of Teacher Education',
            'CF' => 'College of Fisheries',
            'CTAS' => 'College of Technology and Allied Sciences',
            'CHAS' => 'College of Health and Allied Sciences',
        ],
        'Candijay' => [
            'CFMS' => 'College of Fisheries and Marine Sciences',
            'CTE' => 'College of Teacher Education',
            'CTAS' => 'College of Technology and Allied Sciences',
        ],
        'Clarin' => [
            'CSM' => 'College of Science and Management',
            'CTE' => 'College of Teacher Education',
        ],
    ];

    public const CATEGORIES = [
        'Agriculture & Fisheries', 'Livelihood', 'Health', 'Education', 'Environment', 'Technology & Digital', 'Others',
    ];

    public const SECTORS = [
        'Fisherfolk', 'Farmers', 'Women', 'Youth', 'Senior citizens', 'PWD', '4Ps households', 'Teachers', 'Health workers', 'MSME owners',
    ];

    public function run(): void
    {
        foreach (self::CAMPUSES as $name => $municipality) {
            Campus::firstOrCreate(['name' => $name], ['municipality' => $municipality, 'code' => config("extrack.campus_prefixes.{$name}")]);
        }

        foreach (self::DEPARTMENTS as $campusName => $departments) {
            $campus = Campus::where('name', $campusName)->firstOrFail();

            foreach ($departments as $code => $name) {
                Department::firstOrCreate(['campus_id' => $campus->id, 'code' => $code], ['name' => $name]);
            }
        }

        foreach (self::CATEGORIES as $name) {
            Category::firstOrCreate(['name' => $name]);
        }

        foreach (self::SECTORS as $i => $name) {
            BeneficiarySector::firstOrCreate(['name' => $name], ['position' => $i]);
        }
    }
}
