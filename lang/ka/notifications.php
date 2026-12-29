<?php

return [
    'placed' => [
        'subject' => 'შეკვეთა :number მიღებულია — :site',
        'greeting' => 'გამარჯობა, :name!',
        'intro' => 'მადლობა შეკვეთისთვის. შენი შეკვეთა :number მივიღეთ:',
        'outro' => 'ოპერატორი მალე დაგიკავშირდება მიწოდების დასაზუსტებლად.',
    ],
    'paid' => [
        'subject' => 'გადახდა მიღებულია — :number',
        'intro' => 'შეკვეთის :number გადახდა (:amount) წარმატებით მივიღეთ.',
        'outro' => 'შეკვეთას ვამზადებთ და მალე დაგიკავშირდებით.',
    ],
    'staff' => [
        'placed_subject' => 'ახალი შეკვეთა :number — :amount',
        'placed_greeting' => 'ახალი შეკვეთა :number',
        'paid_subject' => 'გადახდილია :number — :amount',
        'paid_greeting' => 'შეკვეთა :number გადახდილია',
        'customer' => 'მყიდველი: :name, :phone',
        'email' => 'ელფოსტა: :email',
        'quick' => 'სწრაფი შეკვეთა — დაურეკე მისამართის დასაზუსტებლად.',
        'note' => 'კომენტარი: :note',
        'open' => 'ადმინში გახსნა',
    ],
    'total' => 'ჯამი: :amount',
    'payment' => 'გადახდა: :method',
    'address' => 'მისამართი: :address',
    'view_order' => 'შეკვეთის ნახვა',
    'no_reply' => 'ეს წერილი ავტომატურად გაიგზავნა, გთხოვთ, ნუ უპასუხებთ.',
    'no_reply_phone' => 'ეს წერილი ავტომატურად გაიგზავნა, გთხოვთ, ნუ უპასუხებთ. კითხვების შემთხვევაში დაგვირეკეთ: :phone',
    'salutation' => 'პატივისცემით, :site',
    'sms' => [
        'placed' => 'შეკვეთა :number მიღებულია. ჯამი :amount. მალე დაგიკავშირდებით. :site',
        'staff' => 'ახალი შეკვეთა :number, :amount. :name :phone',
        'back_in_stock' => ':site: ":product" ისევ მარაგშია — :price. :url',
        'price_drop' => ':site: ":product" გაიაფდა — ახლა :price. :url',
        'status' => [
            'confirmed' => 'შეკვეთა :number დადასტურდა და მზადდება გასაგზავნად. :site',
            'completed' => 'შეკვეთა :number მიწოდებულია. მადლობა, რომ :site აირჩიეთ!',
            'cancelled' => 'შეკვეთა :number გაუქმდა. კითხვებისთვის: :phone. :site',
        ],
    ],

    'back_in_stock' => [
        'subject' => ':product ისევ მარაგშია — :site',
        'greeting' => 'გამარჯობა!',
        'intro' => 'პროდუქტი, რომელსაც ელოდებოდით — :product — ისევ მარაგშია.',
        'price' => 'ფასი: :price.',
        'action' => 'პროდუქტის ნახვა',
        'outro' => 'ეს შეტყობინება ერთჯერადია.',
    ],

    'referral' => [
        'subject' => 'თქვენი :percent% ფასდაკლება — :site',
        'greeting' => 'გამარჯობა!',
        'intro' => 'თქვენმა მოწვეულმა მეგობარმა პირველი შეკვეთა მიიღო. მადლობა!',
        'code' => 'თქვენი კოდია :code — :percent% ფასდაკლება ერთ შეკვეთაზე, მოქმედებს :date-მდე.',
        'action' => 'კატალოგის ნახვა',
    ],

    'price_drop' => [
        'subject' => ':product გაიაფდა — :site',
        'greeting' => 'გამარჯობა!',
        'intro' => 'პროდუქტი, რომელსაც ადევნებდით თვალს — :product — გაიაფდა.',
        'prices' => 'იყო :old, ახლა :new.',
        'action' => 'პროდუქტის ნახვა',
        'outro' => 'ეს შეტყობინება ერთჯერადია.',
    ],

    'transfer' => [
        'intro' => 'საბანკო გადარიცხვით გადასახდელია :amount. ჩვენი ანგარიშები:',
        'purpose' => 'დანიშნულებაში მიუთითეთ: :purpose',
        'invoice' => 'ინვოისის ჩამოსატვირთად გახსენით შეკვეთა ქვემოთ მოცემული ღილაკით.',
    ],
];
