<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $onlineImages = [
            // مجات
            'white-classic-mug' => 'https://images.unsplash.com/photo-1514228742587-6b1558fcca3d?auto=format&fit=crop&w=800&q=80',
            'magic-mug' => 'https://images.unsplash.com/photo-1577937927133-66ef06acdf18?auto=format&fit=crop&w=800&q=80',
            'colored-inside-mug' => 'https://images.unsplash.com/photo-1544787219-7f47ccb76574?auto=format&fit=crop&w=800&q=80',
            'large-mug' => 'https://images.unsplash.com/photo-1509042239860-f550ce710b93?auto=format&fit=crop&w=800&q=80',
            'travel-mug' => 'https://images.unsplash.com/photo-1572119865084-43c285814d63?auto=format&fit=crop&w=800&q=80',
            'gold-handle-mug' => 'https://images.unsplash.com/photo-1517256064527-09c73fc73e38?auto=format&fit=crop&w=800&q=80',

            // تيشيرتات
            'white-cotton-tshirt' => 'https://images.unsplash.com/photo-1521572163474-6864f9cf17ab?auto=format&fit=crop&w=800&q=80',
            'black-tshirt' => 'https://images.unsplash.com/photo-1503341504253-dff4815485f1?auto=format&fit=crop&w=800&q=80',
            'oversize-tshirt' => 'https://images.unsplash.com/photo-1583743814966-8936f5b7be1a?auto=format&fit=crop&w=800&q=80',
            'polo-tshirt' => 'https://images.unsplash.com/photo-1625910513413-5fc45e23e5f5?auto=format&fit=crop&w=800&q=80',
            'kids-tshirt' => 'https://images.unsplash.com/photo-1519238263530-99bdd11df2ea?auto=format&fit=crop&w=800&q=80',

            // ميداليات
            'acrylic-keychain' => 'https://images.unsplash.com/photo-1618354691373-d851c5c3a990?auto=format&fit=crop&w=800&q=80',
            'metal-keychain' => 'https://images.unsplash.com/photo-1582139329536-e7284fece509?auto=format&fit=crop&w=800&q=80',
            'wooden-keychain' => 'https://images.unsplash.com/photo-1590736969955-71cc94901144?auto=format&fit=crop&w=800&q=80',
            'leather-keychain' => 'https://images.unsplash.com/photo-1627123424574-724758594e93?auto=format&fit=crop&w=800&q=80',

            // هوديز
            'black-hoodie' => 'https://images.unsplash.com/photo-1556821840-3a63f95609a7?auto=format&fit=crop&w=800&q=80',
            'white-hoodie' => 'https://images.unsplash.com/photo-1620799140408-edc6dcb6d633?auto=format&fit=crop&w=800&q=80',
            'grey-hoodie' => 'https://images.unsplash.com/photo-1578768079052-aa76e52ff62e?auto=format&fit=crop&w=800&q=80',

            // كابات
            'classic-cap' => 'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?auto=format&fit=crop&w=800&q=80',
            'trucker-cap' => 'https://images.unsplash.com/photo-1521369909029-2afed882baee?auto=format&fit=crop&w=800&q=80',

            // كفرات موبايل
            'clear-phone-case' => 'https://images.unsplash.com/photo-1601784551446-20c9e07cdbdb?auto=format&fit=crop&w=800&q=80',
            'silicone-phone-case' => 'https://images.unsplash.com/photo-1586105251261-72a756497a11?auto=format&fit=crop&w=800&q=80',
            'glossy-phone-case' => 'https://images.unsplash.com/photo-1541877944-ac82a091518a?auto=format&fit=crop&w=800&q=80',

            // نوت بوك وأجندات
            'a5-notebook' => 'https://images.unsplash.com/photo-1531346878377-a5be20888e57?auto=format&fit=crop&w=800&q=80',
            'yearly-planner' => 'https://images.unsplash.com/photo-1506784983877-45594efa4cbe?auto=format&fit=crop&w=800&q=80',
            'spiral-notebook' => 'https://images.unsplash.com/photo-1544816155-12df9643f363?auto=format&fit=crop&w=800&q=80',
        ];

        $defaultImage = 'https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=800&q=80';

        $catalog = [
            [
                'مجات',
                'mugs',
                [
                    ['مج أبيض كلاسيك', 'white-classic-mug', 120, true, 'مج سيراميك أبيض 11 أونصة، مناسب للطباعة بأي تصميم.'],
                    ['مج سحري', 'magic-mug', 180, true, 'مج أسود بتظهر عليه الصورة لما يتحط فيه مشروب ساخن.'],
                    ['مج بلون من جوه', 'colored-inside-mug', 140, true, 'مج أبيض من برة وملوّن من جوه.'],
                    ['مج كبير 15 أونصة', 'large-mug', 160, true, 'مج سيراميك كبير للقهوة والشاي.'],
                    ['مج سفر ستانلس', 'travel-mug', 280, true, 'مج ستانلس بغطاء يحافظ على حرارة المشروب.'],
                    ['مج بيج بمقبض ذهبي', 'gold-handle-mug', 190, false, 'مج جاهز بتصميم ثابت، مناسب للهدايا.'],
                ]
            ],
            [
                'تيشيرتات',
                't-shirts',
                [
                    ['تيشيرت قطن أبيض', 'white-cotton-tshirt', 250, true, 'تيشيرت قطن 100% بمقاسات مختلفة.'],
                    ['تيشيرت أسود', 'black-tshirt', 260, true, 'تيشيرت أسود قطن، مناسب للطباعة.'],
                    ['تيشيرت أوفر سايز', 'oversize-tshirt', 300, true, 'قصّة أوفر سايز مريحة بقماش تقيل.'],
                    ['تيشيرت بولو', 'polo-tshirt', 320, true, 'بولو بياقة، مناسب لتطريز اللوجو.'],
                    ['تيشيرت أطفال', 'kids-tshirt', 180, true, 'تيشيرت قطن ناعم للأطفال.'],
                ]
            ],
            [
                'ميداليات',
                'keychains',
                [
                    ['ميدالية أكريليك', 'acrylic-keychain', 60, true, 'ميدالية أكريليك شفافة بطباعة على الوش.'],
                    ['ميدالية معدن', 'metal-keychain', 80, false, 'ميدالية معدن جاهزة بتصميم ثابت.'],
                    ['ميدالية خشب', 'wooden-keychain', 70, true, 'ميدالية خشب بنقش ليزر.'],
                    ['ميدالية جلد', 'leather-keychain', 90, true, 'ميدالية جلد صناعي بحفر اسم أو حروف.'],
                ]
            ],
            [
                'هوديز',
                'hoodies',
                [
                    ['هودي أسود', 'black-hoodie', 550, true, 'هودي قطن بطانة داخلية، مناسب للطباعة.'],
                    ['هودي أبيض', 'white-hoodie', 550, true, 'هودي أبيض بقبعة وجيب أمامي.'],
                    ['هودي رمادي', 'grey-hoodie', 560, true, 'هودي رمادي ميلانج مريح للشتاء.'],
                ]
            ],
            [
                'كابات',
                'caps',
                [
                    ['كاب كلاسيك', 'classic-cap', 150, true, 'كاب قطن بمقاس قابل للتعديل.'],
                    ['كاب تراكر', 'trucker-cap', 170, true, 'كاب بشبك خلفي، مناسب للصيف.'],
                ]
            ],
            [
                'كفرات موبايل',
                'phone-cases',
                [
                    ['كفر شفاف', 'clear-phone-case', 100, true, 'كفر شفاف بطباعة صورة على الضهر.'],
                    ['كفر سيليكون', 'silicone-phone-case', 110, true, 'كفر سيليكون بألوان مختلفة.'],
                    ['كفر صلب لامع', 'glossy-phone-case', 130, true, 'كفر صلب بسطح لامع للطباعة الواضحة.'],
                ]
            ],
            [
                'نوت بوك وأجندات',
                'notebooks',
                [
                    ['نوت بوك A5', 'a5-notebook', 90, true, 'نوت بوك بغلاف مطبوع و100 ورقة.'],
                    ['أجندة سنوية', 'yearly-planner', 150, true, 'أجندة بغلاف مخصص وصفحات منظمة.'],
                    ['نوت بوك سلك', 'spiral-notebook', 80, true, 'نوت بوك بسلك معدني وغلاف قابل للتصميم.'],
                ]
            ],
        ];

        foreach ($catalog as $i => [$categoryName, $categorySlug, $products]) {
            $category = Category::updateOrCreate(
                ['slug' => $categorySlug],
                ['name' => $categoryName, 'sort_order' => $i + 1, 'is_active' => true]
            );

            foreach ($products as [$name, $slug, $price, $customizable, $description]) {
                $category->products()->updateOrCreate(
                    ['slug' => $slug],
                    [
                        'name' => $name,
                        'price' => $price,
                        'is_customizable' => $customizable,
                        'description' => $description,
                        'image' => $onlineImages[$slug] ?? $defaultImage,
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}