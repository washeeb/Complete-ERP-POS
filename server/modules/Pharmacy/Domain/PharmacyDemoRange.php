<?php

namespace Modules\Pharmacy\Domain;

use App\Domain\Demo\DemoStock;
use App\Domain\Support\Actor;
use App\Models\Industry;
use App\Modules\Hooks\DemoRange;
use Modules\Pharmacy\Models\DrugInteraction;

/** The sales demo's pharmacy range: medicines in batches with expiry dates, prescription-only and controlled lines, NHIS prices. */
final class PharmacyDemoRange implements DemoRange
{
    public function module(): string
    {
        return 'pharmacy';
    }

    public function products(Actor $actor, Industry $industry): array
    {
        // name, category, price, cost, generic, strength, form, schedule, unit, NHIS price (GHS) or null, stock
        $rows = [
            ['Paracetamol 500mg Tablets (M&G) 10s', 'Pain and fever', '4.00', '2.40', 'Paracetamol', '500mg', 'tablet', 'otc', 'STRIP', '2.50', 300],
            ['Panadol Extra 10s', 'Pain and fever', '18.00', '13.00', 'Paracetamol + caffeine', '500mg/65mg', 'tablet', 'otc', 'STRIP', null, 150],
            ['Ibuprofen 400mg Tablets 10s', 'Pain and fever', '6.00', '3.80', 'Ibuprofen', '400mg', 'tablet', 'otc', 'STRIP', '4.00', 200],
            ['Diclofenac 50mg Tablets 10s', 'Pain and fever', '7.50', '4.50', 'Diclofenac sodium', '50mg', 'tablet', 'pom', 'STRIP', '5.00', 150],
            ['Tramadol 50mg Capsules 10s', 'Pain and fever', '22.00', '15.00', 'Tramadol', '50mg', 'capsule', 'controlled', 'STRIP', null, 40],
            ['Coartem 20/120 Tablets 24s', 'Malaria', '55.00', '41.00', 'Artemether + lumefantrine', '20mg/120mg', 'tablet', 'pom', 'PK', '38.00', 120],
            ['Lonart Suspension 60ml', 'Malaria', '45.00', '33.00', 'Artemether + lumefantrine', '180mg/1080mg', 'suspension', 'pom', 'BTL', '32.00', 60],
            ['Malaria Test Kit (RDT)', 'Malaria', '25.00', '14.00', 'Malaria rapid test', '', 'kit', 'otc', 'PC', null, 100],
            ['Amoxicillin 500mg Capsules 21s', 'Antibiotics', '28.00', '18.00', 'Amoxicillin', '500mg', 'capsule', 'pom', 'PK', '15.00', 120],
            ['Augmentin 625mg Tablets 14s', 'Antibiotics', '120.00', '92.00', 'Amoxicillin + clavulanic acid', '625mg', 'tablet', 'pom', 'PK', null, 50],
            ['Ciprofloxacin 500mg Tablets 10s', 'Antibiotics', '25.00', '15.00', 'Ciprofloxacin', '500mg', 'tablet', 'pom', 'STRIP', '12.00', 100],
            ['Metronidazole 400mg Tablets 21s', 'Antibiotics', '15.00', '9.00', 'Metronidazole', '400mg', 'tablet', 'pom', 'PK', '8.00', 120],
            ['Azithromycin 500mg Tablets 3s', 'Antibiotics', '35.00', '22.00', 'Azithromycin', '500mg', 'tablet', 'pom', 'PK', null, 80],
            ['Amlodipine 10mg Tablets 28s', 'Heart and blood pressure', '30.00', '18.00', 'Amlodipine', '10mg', 'tablet', 'pom', 'PK', '14.00', 100],
            ['Lisinopril 10mg Tablets 28s', 'Heart and blood pressure', '32.00', '20.00', 'Lisinopril', '10mg', 'tablet', 'pom', 'PK', '15.00', 80],
            ['Atorvastatin 20mg Tablets 28s', 'Heart and blood pressure', '48.00', '30.00', 'Atorvastatin', '20mg', 'tablet', 'pom', 'PK', null, 60],
            ['Metformin 500mg Tablets 28s', 'Diabetes', '18.00', '10.00', 'Metformin', '500mg', 'tablet', 'pom', 'PK', '9.00', 150],
            ['Glibenclamide 5mg Tablets 28s', 'Diabetes', '12.00', '6.50', 'Glibenclamide', '5mg', 'tablet', 'pom', 'PK', '6.00', 100],
            ['Accu-Chek Test Strips 50s', 'Diabetes', '160.00', '120.00', 'Glucose test strips', '', 'strip', 'otc', 'PK', null, 30],
            ['Omeprazole 20mg Capsules 14s', 'Stomach', '20.00', '11.00', 'Omeprazole', '20mg', 'capsule', 'otc', 'PK', '9.00', 120],
            ['Gestid Antacid Tablets 20s', 'Stomach', '15.00', '9.50', 'Aluminium + magnesium hydroxide', '', 'tablet', 'otc', 'PK', null, 100],
            ['ORS Sachets 10s', 'Stomach', '12.00', '6.00', 'Oral rehydration salts', '', 'powder', 'otc', 'PK', '6.00', 150],
            ['Loratadine 10mg Tablets 10s', 'Cough, cold and allergy', '12.00', '6.00', 'Loratadine', '10mg', 'tablet', 'otc', 'STRIP', '5.00', 150],
            ['Benylin Cough Syrup 100ml', 'Cough, cold and allergy', '38.00', '27.00', 'Diphenhydramine', '14mg/5ml', 'syrup', 'otc', 'BTL', null, 80],
            ['Salbutamol Inhaler 100mcg', 'Cough, cold and allergy', '45.00', '30.00', 'Salbutamol', '100mcg', 'inhaler', 'pom', 'PC', '28.00', 50],
            ['Vitamin C 1000mg Effervescent 20s', 'Vitamins', '35.00', '22.00', 'Ascorbic acid', '1000mg', 'tablet', 'otc', 'TUBE', null, 120],
            ['Multivitamin Syrup 200ml', 'Vitamins', '28.00', '17.00', 'Multivitamins', '', 'syrup', 'otc', 'BTL', null, 80],
            ['Folic Acid 5mg Tablets 28s', 'Vitamins', '8.00', '4.00', 'Folic acid', '5mg', 'tablet', 'otc', 'PK', '4.00', 150],
            ['Ferrous Sulphate 200mg Tablets 28s', 'Vitamins', '10.00', '5.00', 'Ferrous sulphate', '200mg', 'tablet', 'otc', 'PK', '5.00', 120],
            ['Hydrocortisone Cream 1% 15g', 'Skin', '18.00', '10.00', 'Hydrocortisone', '1%', 'cream', 'pom', 'TUBE', '9.00', 80],
            ['Clotrimazole Cream 1% 20g', 'Skin', '15.00', '8.50', 'Clotrimazole', '1%', 'cream', 'otc', 'TUBE', '7.50', 100],
            ['Calamine Lotion 100ml', 'Skin', '14.00', '8.00', 'Calamine', '', 'lotion', 'otc', 'BTL', null, 70],
            ['Diazepam 5mg Tablets 10s', 'Controlled medicines', '20.00', '12.00', 'Diazepam', '5mg', 'tablet', 'controlled', 'STRIP', null, 30],
            ['Pregnancy Test Strip', 'Tests and devices', '8.00', '3.50', 'hCG test', '', 'strip', 'otc', 'PC', null, 150],
            ['Digital Thermometer', 'Tests and devices', '45.00', '28.00', '', '', 'device', 'otc', 'PC', null, 40],
            ['Omron Blood Pressure Monitor M2', 'Tests and devices', '480.00', '360.00', '', '', 'device', 'otc', 'PC', null, 10],
            ['Surgical Face Masks 50s', 'First aid', '40.00', '22.00', '', '', 'pack', 'otc', 'PK', null, 60],
            ['Hand Sanitiser 500ml', 'First aid', '30.00', '18.00', '', '', 'gel', 'otc', 'BTL', null, 80],
            ['Plaster Strips 100s', 'First aid', '25.00', '14.00', '', '', 'pack', 'otc', 'PK', null, 70],
            ['Crepe Bandage 10cm', 'First aid', '12.00', '6.50', '', '', 'bandage', 'otc', 'PC', '6.00', 90],
        ];

        return array_map(fn ($r) => [$r[0], $r[1], $r[2], $r[3], array_filter([
            'generic_name' => $r[4], 'strength' => $r[5], 'dosage_form' => $r[6], 'drug_schedule' => $r[7], 'unit' => $r[8],
            'nhis_price_minor' => $r[9] !== null ? (int) round((float) $r[9] * 100) : null, 'stock' => $r[10],
            'track_batches' => true, 'tax' => 'EXEMPT', // medicines carry no VAT in Ghana
        ], fn ($v) => $v !== null && $v !== '')], $rows);
    }

    public function extras(Actor $actor, Industry $industry, array $branches, DemoStock $stock): string
    {
        return DrugInteraction::exists() ? '' : app(PharmacyService::class)->addStarter($actor).' drug interactions';
    }
}
