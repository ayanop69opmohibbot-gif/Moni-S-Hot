<?php
// Default data used by install.php and by "Reset Menu to Defaults" in the admin panel.
return [
    'admin' => [
        'username' => 'admin',
        'password' => 'admin123',
    ],
    'categories' => [
        ['name' => 'beef',    'image' => 'beef c  image 2.jpeg'],
        ['name' => 'Chicken', 'image' => 'for c 1.jpeg'],
        ['name' => 'kabab',   'image' => 'kabab c image 3.jpeg'],
    ],
    'products' => [
        [
            'title' => 'Beef Behari Boti', 'category' => 'beef', 'price' => 899,
            'image' => 'beef b boti.jpeg', 'best_seller' => 1, 'available' => 1,
            'description' => 'Melt in mouth pieces of beef marinated in spices and barbecued to perfection on charcoal grill.',
        ],
        [
            'title' => 'Chicken Behari Boti', 'category' => 'Chicken', 'price' => 899,
            'image' => 'chicken b boti.jpeg', 'best_seller' => 1, 'available' => 1,
            'description' => 'Melt in mouth pieces of chicken marinated in spices and barbecued to perfection on charcoal grill.',
        ],
        [
            'title' => 'Chicken Malai Boti', 'category' => 'Chicken', 'price' => 799,
            'image' => 'malai boti.jpeg', 'best_seller' => 1, 'available' => 1,
            'description' => 'Boneless Chicken piece marinated in a creamy based marination, cooked to perfection.',
        ],
        [
            'title' => 'Chicken Cheese Kabab', 'category' => 'kabab', 'price' => 699,
            'image' => 'kabab 1.jpeg', 'best_seller' => 0, 'available' => 1,
            'description' => 'Minced chicken kabab with tinch of spices along with oozing cheese, cooked over live charcoals.',
        ],
        [
            'title' => 'Seekh Kabab (Beef)', 'category' => 'kabab', 'price' => 699,
            'image' => 'kabab 2.jpeg', 'best_seller' => 0, 'available' => 1,
            'description' => 'Minced Beef kebabs marinated in green chilies, onion and coriander, cooked over live charcoals.',
        ],
    ],
];
