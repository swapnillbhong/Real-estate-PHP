<?php
// install.php — EstateHub Database Installer & Demo Seeder
// ─────────────────────────────────────────────────────────
// Visit once to set up the database.
// IMPORTANT: Delete or restrict this file after installation on production.

define('DB_HOST',    'sql211.infinityfree.com');
define('DB_NAME',    'if0_41298992_realestate');
define('DB_USER',    'if0_41298992');
define('DB_PASS',    'HXbL8sI2jH4gEc8');
define('DB_CHARSET', 'utf8mb4');
define('APP_URL',    '');
define('APP_NAME',   'EstateHub');

if (session_status() === PHP_SESSION_NONE) session_start();

// ── Helpers ──────────────────────────────────────────────────────────────────
function install_redirect($url) { header("Location: $url"); exit; }

$steps   = [];
$errors  = [];

function step($msg) { global $steps; $steps[] = $msg; }
function err($msg)  { global $errors; $errors[] = $msg; }

// ── Handle form submission ────────────────────────────────────────────────────
$ran = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['install'])) {
    $ran = true;

    $db_host = trim($_POST['db_host'] ?? 'localhost');
    $db_name = trim($_POST['db_name'] ?? DB_NAME);
    $db_user = trim($_POST['db_user'] ?? DB_USER);
    $db_pass = $_POST['db_pass'] ?? DB_PASS;

    // ── Connect ───────────────────────────────────────────────────────────────
    try {
        $pdo = new PDO(
            "mysql:host=$db_host;charset=".DB_CHARSET,
            $db_user, $db_pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        step("Connected to MySQL server at <code>$db_host</code>.");
    } catch (PDOException $e) {
        err("Cannot connect to MySQL: " . $e->getMessage());
        goto render;
    }

    // ── Create database (skip on shared hosting if it already exists) ─────────
    try {
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        step("Database <code>$db_name</code> ready.");
    } catch (PDOException $e) {
        // On shared hosting CREATE DATABASE may be forbidden — try to continue
        step("Note: could not CREATE DATABASE (shared hosting?): " . $e->getMessage());
    }

    try {
        $pdo->exec("USE `$db_name`");
        step("Using database <code>$db_name</code>.");
    } catch (PDOException $e) {
        err("Cannot select database <code>$db_name</code>: " . $e->getMessage());
        goto render;
    }

    // ── Create tables ─────────────────────────────────────────────────────────
    $tables = [

    "CREATE TABLE IF NOT EXISTS users (
        id INT PRIMARY KEY AUTO_INCREMENT,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin','agent','buyer') DEFAULT 'buyer',
        phone VARCHAR(20),
        avatar VARCHAR(255),
        status ENUM('active','inactive','banned') DEFAULT 'active',
        email_verified TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS agent_profiles (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT UNIQUE NOT NULL,
        agency_name VARCHAR(200),
        license_no VARCHAR(100),
        bio TEXT,
        experience_years INT DEFAULT 0,
        specialization VARCHAR(200),
        languages VARCHAR(200),
        location VARCHAR(150),
        website VARCHAR(255),
        facebook VARCHAR(255),
        instagram VARCHAR(255),
        verified TINYINT(1) DEFAULT 0,
        total_sales INT DEFAULT 0,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS properties (
        id INT PRIMARY KEY AUTO_INCREMENT,
        agent_id INT NOT NULL,
        title VARCHAR(250) NOT NULL,
        description TEXT NOT NULL,
        listing_type ENUM('sale','rent') DEFAULT 'sale',
        property_type ENUM('apartment','house','villa','land','office','shop','warehouse') DEFAULT 'apartment',
        price DECIMAL(14,2) NOT NULL,
        price_period ENUM('total','monthly','yearly') DEFAULT 'total',
        bedrooms TINYINT DEFAULT 0,
        bathrooms TINYINT DEFAULT 0,
        area_sqft DECIMAL(10,2),
        floor INT,
        total_floors INT,
        furnishing ENUM('furnished','semi-furnished','unfurnished') DEFAULT 'unfurnished',
        city VARCHAR(100),
        location_address VARCHAR(255),
        zip VARCHAR(20),
        amenities TEXT,
        main_image VARCHAR(255),
        images TEXT,
        status ENUM('pending','approved','rejected','sold','rented','draft') DEFAULT 'pending',
        featured TINYINT(1) DEFAULT 0,
        admin_notes TEXT,
        views INT DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (agent_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS inquiries (
        id INT PRIMARY KEY AUTO_INCREMENT,
        property_id INT NOT NULL,
        agent_id INT NOT NULL,
        user_id INT,
        sender_name VARCHAR(100) NOT NULL,
        sender_email VARCHAR(100) NOT NULL,
        sender_phone VARCHAR(20),
        message TEXT NOT NULL,
        inquiry_type ENUM('info','viewing','offer') DEFAULT 'info',
        status ENUM('new','read','replied') DEFAULT 'new',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
        FOREIGN KEY (agent_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS saved_properties (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        property_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_save (user_id, property_id),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
    ) ENGINE=InnoDB",

    "CREATE TABLE IF NOT EXISTS notifications (
        id INT PRIMARY KEY AUTO_INCREMENT,
        user_id INT NOT NULL,
        title VARCHAR(200) NOT NULL,
        message TEXT NOT NULL,
        type ENUM('info','success','warning','danger') DEFAULT 'info',
        link VARCHAR(255),
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB",

    ];

    $index_sqls = [
        "CREATE INDEX IF NOT EXISTS idx_prop_status  ON properties(status)",
        "CREATE INDEX IF NOT EXISTS idx_prop_agent   ON properties(agent_id)",
        "CREATE INDEX IF NOT EXISTS idx_prop_type    ON properties(listing_type, property_type)",
        "CREATE INDEX IF NOT EXISTS idx_prop_city    ON properties(city)",
        "CREATE INDEX IF NOT EXISTS idx_inq_agent    ON inquiries(agent_id)",
        "CREATE INDEX IF NOT EXISTS idx_inq_property ON inquiries(property_id)",
        "CREATE INDEX IF NOT EXISTS idx_notif_user   ON notifications(user_id, is_read)",
    ];

    $table_names = ['users','agent_profiles','properties','inquiries','saved_properties','notifications'];
    foreach ($tables as $i => $sql) {
        try {
            $pdo->exec($sql);
            step("Table <code>{$table_names[$i]}</code> created / verified.");
        } catch (PDOException $e) {
            err("Failed creating table <code>{$table_names[$i]}</code>: " . $e->getMessage());
        }
    }
    foreach ($index_sqls as $isql) {
        try { $pdo->exec($isql); } catch (PDOException $e) { /* indexes may already exist — ignore */ }
    }
    step("Indexes created.");

    // ── Upload directories ────────────────────────────────────────────────────
    $dirs = [
        __DIR__ . '/assets/uploads/properties',
        __DIR__ . '/assets/uploads/avatars',
        __DIR__ . '/assets/uploads/logos',
    ];
    foreach ($dirs as $d) {
        if (!is_dir($d)) {
            mkdir($d, 0755, true);
            step("Created directory <code>" . str_replace(__DIR__, '', $d) . "</code>.");
        } else {
            step("Directory <code>" . str_replace(__DIR__, '', $d) . "</code> already exists.");
        }
    }

    // ── Demo seed data ────────────────────────────────────────────────────────
    if (!empty($_POST['seed'])) {

        // Check if already seeded
        $already = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        if ($already > 0) {
            step("Seed skipped — database already contains $already user(s). Clear tables first to re-seed.");
            goto render;
        }

        // ── Users ─────────────────────────────────────────────────────────────
        $users_data = [
            ['Admin User',    'admin@realestate.com',  'admin123',  'admin',  '+91 9800000001'],
            ['Raj Malhotra',  'agent@realestate.com',  'agent123',  'agent',  '+91 9800000002'],
            ['Priya Singh',   'agent2@realestate.com', 'agent123',  'agent',  '+91 9800000003'],
            ['Arjun Kapoor',  'buyer@realestate.com',  'buyer123',  'buyer',  '+91 9800000004'],
            ['Neha Sharma',   'buyer2@realestate.com', 'buyer123',  'buyer',  '+91 9800000005'],
        ];
        $user_ids = [];
        $ins_user = $pdo->prepare(
            "INSERT INTO users (name, email, password, role, phone, status, email_verified)
             VALUES (?, ?, ?, ?, ?, 'active', 1)"
        );
        foreach ($users_data as $u) {
            $ins_user->execute([$u[0], $u[1], password_hash($u[2], PASSWORD_DEFAULT), $u[3], $u[4]]);
            $user_ids[$u[1]] = (int)$pdo->lastInsertId();
        }
        step("Inserted " . count($users_data) . " demo users.");

        // ── Agent Profiles ────────────────────────────────────────────────────
        $agent1 = $user_ids['agent@realestate.com'];
        $agent2 = $user_ids['agent2@realestate.com'];

        $ins_ap = $pdo->prepare(
            "INSERT INTO agent_profiles
                (user_id, agency_name, license_no, bio, experience_years, specialization, languages, location, verified, total_sales)
             VALUES (?,?,?,?,?,?,?,?,?,?)"
        );
        $ins_ap->execute([
            $agent1,
            'Malhotra Realty',
            'MH-RE-2019-4521',
            'Raj Malhotra is a seasoned real estate professional with over 8 years of experience helping clients find their dream homes across Mumbai and Pune. Specializing in luxury apartments and villas, Raj is known for his market insight and transparent approach.',
            8,
            'Residential, Luxury',
            'English, Hindi, Marathi',
            'Mumbai',
            1,
            47,
        ]);
        $ins_ap->execute([
            $agent2,
            'Singh Properties',
            'DL-RE-2021-8834',
            'Priya Singh is a dynamic agent based in Delhi with a passion for connecting families to their perfect homes. With 5 years in the industry and a focus on affordable housing and commercial spaces, she brings energy and expertise to every deal.',
            5,
            'Affordable Housing, Commercial',
            'English, Hindi, Punjabi',
            'Delhi',
            1,
            28,
        ]);
        step("Inserted 2 agent profiles.");

        // ── Properties ────────────────────────────────────────────────────────
        $props = [
            // agent1 — Mumbai
            [
                'agent_id'         => $agent1,
                'title'            => '3 BHK Luxury Apartment in Bandra West',
                'description'      => 'Stunning sea-facing 3BHK apartment on the 18th floor of a premium high-rise in Bandra West. Fully furnished with designer interiors, modular kitchen, and panoramic views of the Arabian Sea. Walking distance to top restaurants, schools, and malls.',
                'listing_type'     => 'sale',
                'property_type'    => 'apartment',
                'price'            => 25000000,
                'price_period'     => 'total',
                'bedrooms'         => 3,
                'bathrooms'        => 3,
                'area_sqft'        => 1850,
                'floor'            => 18,
                'total_floors'     => 24,
                'furnishing'       => 'furnished',
                'city'             => 'Mumbai',
                'location_address' => 'Bandra West, Mumbai, Maharashtra',
                'zip'              => '400050',
                'amenities'        => json_encode(['Swimming Pool','Parking','Gym / Fitness Center','24/7 Security','Elevator / Lift','CCTV','Power Backup','Intercom']),
                'status'           => 'approved',
                'featured'         => 1,
                'views'            => 342,
            ],
            [
                'agent_id'         => $agent1,
                'title'            => '2 BHK Apartment for Rent in Powai',
                'description'      => 'Well-maintained 2BHK apartment in a gated society near Hiranandani Gardens, Powai. Semi-furnished with wardrobes and AC in all rooms. Close to IIT Bombay, Powai Lake, and major IT parks. Ideal for working professionals.',
                'listing_type'     => 'rent',
                'property_type'    => 'apartment',
                'price'            => 55000,
                'price_period'     => 'monthly',
                'bedrooms'         => 2,
                'bathrooms'        => 2,
                'area_sqft'        => 1100,
                'floor'            => 5,
                'total_floors'     => 12,
                'furnishing'       => 'semi-furnished',
                'city'             => 'Mumbai',
                'location_address' => 'Hiranandani Gardens, Powai, Mumbai',
                'zip'              => '400076',
                'amenities'        => json_encode(['Parking','Gym / Fitness Center','24/7 Security','Elevator / Lift','Garden / Lawn','Children Play Area']),
                'status'           => 'approved',
                'featured'         => 1,
                'views'            => 218,
            ],
            [
                'agent_id'         => $agent1,
                'title'            => '4 BHK Villa for Sale in Lonavala',
                'description'      => 'Exquisite independent villa perched on a hillside in Lonavala, offering breathtaking valley views. Spread across 4500 sq ft, featuring 4 ensuite bedrooms, a private pool, landscaped garden, and a fully equipped outdoor BBQ area. Perfect as a holiday home or permanent residence.',
                'listing_type'     => 'sale',
                'property_type'    => 'villa',
                'price'            => 38000000,
                'price_period'     => 'total',
                'bedrooms'         => 4,
                'bathrooms'        => 4,
                'area_sqft'        => 4500,
                'floor'            => 0,
                'total_floors'     => 2,
                'furnishing'       => 'furnished',
                'city'             => 'Pune',
                'location_address' => 'Lonavala, Pune District, Maharashtra',
                'zip'              => '410401',
                'amenities'        => json_encode(['Swimming Pool','Parking','Garden / Lawn','Air Conditioning','Balcony / Terrace','CCTV','Power Backup','Solar Power','Rainwater Harvesting']),
                'status'           => 'approved',
                'featured'         => 1,
                'views'            => 504,
            ],
            [
                'agent_id'         => $agent1,
                'title'            => 'Commercial Office Space in BKC',
                'description'      => 'Premium Grade-A office space available for lease in Bandra Kurla Complex, Mumbai\'s top business district. 3200 sq ft open floor plan on the 10th floor with 24/7 facilities, dedicated parking, and high-speed fibre connectivity.',
                'listing_type'     => 'rent',
                'property_type'    => 'office',
                'price'            => 280000,
                'price_period'     => 'monthly',
                'bedrooms'         => 0,
                'bathrooms'        => 3,
                'area_sqft'        => 3200,
                'floor'            => 10,
                'total_floors'     => 20,
                'furnishing'       => 'furnished',
                'city'             => 'Mumbai',
                'location_address' => 'Bandra Kurla Complex (BKC), Mumbai',
                'zip'              => '400051',
                'amenities'        => json_encode(['Parking','24/7 Security','Elevator / Lift','Air Conditioning','Power Backup','CCTV','Wifi / Internet','Intercom']),
                'status'           => 'approved',
                'featured'         => 0,
                'views'            => 156,
            ],
            [
                'agent_id'         => $agent1,
                'title'            => 'Residential Plot for Sale in Navi Mumbai',
                'description'      => 'Prime residential plot in a rapidly developing node of Navi Mumbai. CIDCO approved with clear title. Excellent connectivity to CBD Belapur and Vashi. Corner plot with road access on two sides — ideal for building your dream bungalow.',
                'listing_type'     => 'sale',
                'property_type'    => 'land',
                'price'            => 8500000,
                'price_period'     => 'total',
                'bedrooms'         => 0,
                'bathrooms'        => 0,
                'area_sqft'        => 2400,
                'floor'            => null,
                'total_floors'     => null,
                'furnishing'       => 'unfurnished',
                'city'             => 'Mumbai',
                'location_address' => 'Kharghar, Navi Mumbai, Maharashtra',
                'zip'              => '410210',
                'amenities'        => json_encode([]),
                'status'           => 'approved',
                'featured'         => 0,
                'views'            => 89,
            ],

            // agent2 — Delhi / Gurgaon
            [
                'agent_id'         => $agent2,
                'title'            => '3 BHK Builder Floor in South Delhi',
                'description'      => 'Spacious 3BHK builder floor in a quiet residential colony in South Delhi. Newly renovated with Italian marble flooring, modular kitchen, and attached bathrooms. Parking for 2 cars. Close to metro, markets, and top schools.',
                'listing_type'     => 'sale',
                'property_type'    => 'house',
                'price'            => 18500000,
                'price_period'     => 'total',
                'bedrooms'         => 3,
                'bathrooms'        => 3,
                'area_sqft'        => 1600,
                'floor'            => 2,
                'total_floors'     => 4,
                'furnishing'       => 'semi-furnished',
                'city'             => 'Delhi',
                'location_address' => 'Greater Kailash II, South Delhi',
                'zip'              => '110048',
                'amenities'        => json_encode(['Parking','24/7 Security','Power Backup','Modular Kitchen','CCTV']),
                'status'           => 'approved',
                'featured'         => 1,
                'views'            => 267,
            ],
            [
                'agent_id'         => $agent2,
                'title'            => '2 BHK Flat for Rent in Gurgaon Sector 50',
                'description'      => 'Modern 2BHK apartment in a gated high-rise society in Gurgaon Sector 50. Fully furnished with premium appliances, 24/7 water supply, and covered parking. Walking distance from Sector 50 metro station and DLF Cybercity.',
                'listing_type'     => 'rent',
                'property_type'    => 'apartment',
                'price'            => 38000,
                'price_period'     => 'monthly',
                'bedrooms'         => 2,
                'bathrooms'        => 2,
                'area_sqft'        => 1050,
                'floor'            => 8,
                'total_floors'     => 15,
                'furnishing'       => 'furnished',
                'city'             => 'Delhi',
                'location_address' => 'Sector 50, Gurgaon, Haryana',
                'zip'              => '122018',
                'amenities'        => json_encode(['Swimming Pool','Parking','Gym / Fitness Center','24/7 Security','Elevator / Lift','Air Conditioning','CCTV','Children Play Area','Club House']),
                'status'           => 'approved',
                'featured'         => 1,
                'views'            => 312,
            ],
            [
                'agent_id'         => $agent2,
                'title'            => 'Retail Shop for Sale in Connaught Place',
                'description'      => 'Ground floor retail shop on a prime corner plot in Connaught Place, New Delhi\'s iconic commercial hub. High foot traffic location ideal for fashion, F&B, or lifestyle brands. Rare investment opportunity in one of India\'s most sought-after retail destinations.',
                'listing_type'     => 'sale',
                'property_type'    => 'shop',
                'price'            => 12000000,
                'price_period'     => 'total',
                'bedrooms'         => 0,
                'bathrooms'        => 1,
                'area_sqft'        => 480,
                'floor'            => 0,
                'total_floors'     => 1,
                'furnishing'       => 'unfurnished',
                'city'             => 'Delhi',
                'location_address' => 'Connaught Place, New Delhi',
                'zip'              => '110001',
                'amenities'        => json_encode(['Parking','24/7 Security','Power Backup','CCTV']),
                'status'           => 'approved',
                'featured'         => 0,
                'views'            => 201,
            ],
            [
                'agent_id'         => $agent2,
                'title'            => '1 BHK Affordable Apartment in Noida Sector 62',
                'description'      => 'Affordable and cozy 1BHK apartment in a well-maintained society in Noida Sector 62. Ready to move in with basic furnishings. Close to Sector 62 metro station, IT hub, and educational institutions. Excellent choice for first-time buyers or investors.',
                'listing_type'     => 'sale',
                'property_type'    => 'apartment',
                'price'            => 3800000,
                'price_period'     => 'total',
                'bedrooms'         => 1,
                'bathrooms'        => 1,
                'area_sqft'        => 620,
                'floor'            => 3,
                'total_floors'     => 8,
                'furnishing'       => 'semi-furnished',
                'city'             => 'Delhi',
                'location_address' => 'Sector 62, Noida, Uttar Pradesh',
                'zip'              => '201309',
                'amenities'        => json_encode(['Parking','24/7 Security','Elevator / Lift','Power Backup']),
                'status'           => 'approved',
                'featured'         => 0,
                'views'            => 143,
            ],
            [
                'agent_id'         => $agent2,
                'title'            => 'Warehouse / Godown for Rent in Delhi NCR',
                'description'      => 'Large industrial warehouse available for long-term lease in Bhiwandi logistics corridor. 18,000 sq ft clear height 22 ft, dock levellers, 3-phase power, and firefighting system in place. Ideal for e-commerce, FMCG, or logistics companies.',
                'listing_type'     => 'rent',
                'property_type'    => 'warehouse',
                'price'            => 350000,
                'price_period'     => 'monthly',
                'bedrooms'         => 0,
                'bathrooms'        => 2,
                'area_sqft'        => 18000,
                'floor'            => 0,
                'total_floors'     => 1,
                'furnishing'       => 'unfurnished',
                'city'             => 'Delhi',
                'location_address' => 'Kundli Industrial Area, Sonipat, Haryana (NCR)',
                'zip'              => '131001',
                'amenities'        => json_encode(['Parking','24/7 Security','CCTV','Power Backup']),
                'status'           => 'approved',
                'featured'         => 0,
                'views'            => 77,
            ],
            // Pending property (to demonstrate approval workflow)
            [
                'agent_id'         => $agent1,
                'title'            => 'New Listing: Studio Apartment in Andheri East',
                'description'      => 'Compact and modern studio apartment perfect for a single professional. Fully furnished, on the 6th floor with city views, close to the Western Express Highway and Andheri metro station.',
                'listing_type'     => 'rent',
                'property_type'    => 'apartment',
                'price'            => 22000,
                'price_period'     => 'monthly',
                'bedrooms'         => 1,
                'bathrooms'        => 1,
                'area_sqft'        => 420,
                'floor'            => 6,
                'total_floors'     => 14,
                'furnishing'       => 'furnished',
                'city'             => 'Mumbai',
                'location_address' => 'Andheri East, Mumbai, Maharashtra',
                'zip'              => '400069',
                'amenities'        => json_encode(['Parking','Elevator / Lift','CCTV','Air Conditioning']),
                'status'           => 'pending',
                'featured'         => 0,
                'views'            => 0,
            ],
        ];

        $ins_prop = $pdo->prepare(
            "INSERT INTO properties
                (agent_id, title, description, listing_type, property_type, price, price_period,
                 bedrooms, bathrooms, area_sqft, floor, total_floors, furnishing, city,
                 location_address, zip, amenities, main_image, images, status, featured, views,
                 created_at)
             VALUES
                (:agent_id,:title,:description,:listing_type,:property_type,:price,:price_period,
                 :bedrooms,:bathrooms,:area_sqft,:floor,:total_floors,:furnishing,:city,
                 :location_address,:zip,:amenities,NULL,'[]',:status,:featured,:views,
                 DATE_SUB(NOW(), INTERVAL :days_ago DAY))"
        );

        $prop_ids = [];
        $days_back = [90, 75, 60, 50, 45, 80, 65, 55, 40, 30, 2];
        foreach ($props as $i => $p) {
            $ins_prop->execute(array_merge($p, ['days_ago' => $days_back[$i] ?? 5]));
            $prop_ids[] = (int)$pdo->lastInsertId();
        }
        step("Inserted " . count($props) . " sample properties.");

        // ── Inquiries ─────────────────────────────────────────────────────────
        $buyer1 = $user_ids['buyer@realestate.com'];
        $buyer2 = $user_ids['buyer2@realestate.com'];

        $inquiries = [
            [$prop_ids[0], $agent1, $buyer1, 'Arjun Kapoor',  'buyer@realestate.com', '+91 9800000004', 'Is the property still available? I would like to schedule a site visit this weekend.', 'viewing', 'new',     8],
            [$prop_ids[0], $agent1, $buyer2, 'Neha Sharma',   'buyer2@realestate.com','+91 9800000005', 'What is your best price for this flat? I am a serious buyer.', 'offer', 'replied', 20],
            [$prop_ids[1], $agent1, $buyer1, 'Arjun Kapoor',  'buyer@realestate.com', '+91 9800000004', 'Is the apartment available from next month? I need it for 12 months minimum.', 'info',    'read',    15],
            [$prop_ids[2], $agent1, $buyer2, 'Neha Sharma',   'buyer2@realestate.com','+91 9800000005', 'I am looking for a holiday villa near Lonavala. Can you arrange a visit?', 'viewing', 'new',     5],
            [$prop_ids[5], $agent2, $buyer1, 'Arjun Kapoor',  'buyer@realestate.com', '+91 9800000004', 'I am interested in the South Delhi builder floor. Is the price negotiable?', 'offer', 'replied', 25],
            [$prop_ids[6], $agent2, $buyer2, 'Neha Sharma',   'buyer2@realestate.com','+91 9800000005', 'Can I visit the Gurgaon apartment this weekend? Looking to shift in 2 months.', 'viewing', 'new',  3],
        ];

        $ins_inq = $pdo->prepare(
            "INSERT INTO inquiries
                (property_id, agent_id, user_id, sender_name, sender_email, sender_phone,
                 message, inquiry_type, status, created_at)
             VALUES (?,?,?,?,?,?,?,?,?, DATE_SUB(NOW(), INTERVAL ? DAY))"
        );
        foreach ($inquiries as $inq) {
            $ins_inq->execute($inq);
        }
        step("Inserted " . count($inquiries) . " sample inquiries.");

        // ── Saved Properties ──────────────────────────────────────────────────
        $saves = [
            [$buyer1, $prop_ids[0]],
            [$buyer1, $prop_ids[2]],
            [$buyer1, $prop_ids[5]],
            [$buyer2, $prop_ids[1]],
            [$buyer2, $prop_ids[6]],
        ];
        $ins_save = $pdo->prepare("INSERT IGNORE INTO saved_properties (user_id, property_id) VALUES (?,?)");
        foreach ($saves as $s) $ins_save->execute($s);
        step("Inserted " . count($saves) . " saved property records.");

        // ── Notifications ─────────────────────────────────────────────────────
        $notifs = [
            // Agent1
            [$agent1, 'Property Approved', 'Your listing "3 BHK Luxury Apartment in Bandra West" has been approved and is now live.', 'success', APP_URL.'/property.php?id='.$prop_ids[0], 0, 3],
            [$agent1, 'New Inquiry Received', 'Arjun Kapoor has sent a viewing request for your Bandra West listing.', 'info', APP_URL.'/agent/inquiries.php', 0, 8],
            [$agent1, 'New Inquiry Received', 'Neha Sharma made an offer on your Bandra West listing.', 'info', APP_URL.'/agent/inquiries.php', 1, 20],
            [$agent1, 'Property Approved', 'Your listing "2 BHK Apartment for Rent in Powai" has been approved.', 'success', APP_URL.'/property.php?id='.$prop_ids[1], 1, 15],
            // Agent2
            [$agent2, 'Property Approved', 'Your listing "3 BHK Builder Floor in South Delhi" has been approved and is now live.', 'success', APP_URL.'/property.php?id='.$prop_ids[5], 1, 25],
            [$agent2, 'New Inquiry Received', 'Neha Sharma requested a viewing for your Gurgaon apartment.', 'info', APP_URL.'/agent/inquiries.php', 0, 3],
            // Buyer1
            [$buyer1, 'Inquiry Replied', 'Agent Raj Malhotra has replied to your inquiry about the Bandra West apartment.', 'success', APP_URL.'/user/inquiries.php', 0, 6],
            [$buyer1, 'Property Price Drop', 'A property on your saved list has had a price update.', 'warning', APP_URL.'/user/saved.php', 1, 10],
            // Buyer2
            [$buyer2, 'Inquiry Replied', 'Agent Priya Singh replied to your inquiry about the South Delhi builder floor.', 'success', APP_URL.'/user/inquiries.php', 0, 7],
            [$buyer2, 'Welcome to EstateHub!', 'Your account is all set. Start browsing thousands of properties.', 'info', APP_URL.'/index.php?view=properties', 1, 30],
            // Admin
            [$user_ids['admin@realestate.com'], 'New Property Pending', 'A new property listing is awaiting your review.', 'warning', APP_URL.'/admin/approve_properties.php', 0, 2],
            [$user_ids['admin@realestate.com'], 'New User Registered', '5 new users have registered in the last 7 days.', 'info', APP_URL.'/admin/users.php', 1, 5],
        ];

        $ins_notif = $pdo->prepare(
            "INSERT INTO notifications (user_id, title, message, type, link, is_read, created_at)
             VALUES (?,?,?,?,?,?, DATE_SUB(NOW(), INTERVAL ? DAY))"
        );
        foreach ($notifs as $n) $ins_notif->execute($n);
        step("Inserted " . count($notifs) . " sample notifications.");

        step("<strong>All demo data seeded successfully!</strong>");
    }
}

render:
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Installer — <?= APP_NAME ?></title>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; background: #0f172a; color: #e2e8f0; min-height: 100vh; display: flex; align-items: flex-start; justify-content: center; padding: 40px 16px; }
.wrap { width: 100%; max-width: 720px; }
.logo { text-align: center; margin-bottom: 32px; }
.logo h1 { font-size: 2rem; color: #fff; letter-spacing: -1px; }
.logo h1 span { color: #d97706; }
.logo p { color: #94a3b8; margin-top: 6px; }
.card { background: #1e293b; border-radius: 16px; padding: 32px; margin-bottom: 24px; border: 1px solid #334155; }
.card h2 { font-size: 1.2rem; color: #f1f5f9; margin-bottom: 20px; display: flex; align-items: center; gap: 8px; }
.form-group { margin-bottom: 18px; }
label { display: block; font-size: .85rem; color: #94a3b8; margin-bottom: 6px; font-weight: 500; }
input[type=text], input[type=password] { width: 100%; padding: 10px 14px; background: #0f172a; border: 1px solid #334155; border-radius: 8px; color: #f1f5f9; font-size: .95rem; transition: border-color .2s; }
input:focus { outline: none; border-color: #1e40af; }
.grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.checkbox-row { display: flex; align-items: center; gap: 10px; margin-top: 4px; }
.checkbox-row input { width: auto; }
.checkbox-row label { margin: 0; color: #e2e8f0; font-size: .9rem; }
.btn { display: inline-flex; align-items: center; gap: 8px; padding: 12px 28px; border: none; border-radius: 10px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: all .2s; text-decoration: none; }
.btn-primary { background: #1e40af; color: #fff; width: 100%; justify-content: center; }
.btn-primary:hover { background: #1d4ed8; }
.log { background: #0f172a; border-radius: 10px; padding: 20px; font-size: .85rem; line-height: 1.7; border: 1px solid #1e293b; }
.log .step { color: #86efac; }
.log .step::before { content: '✓ '; color: #22c55e; }
.log .error { color: #fca5a5; }
.log .error::before { content: '✗ '; color: #ef4444; }
.creds { background: #0f172a; border-radius: 10px; border: 1px solid #1e293b; overflow: hidden; margin-top: 20px; }
.creds-header { padding: 12px 16px; background: #1e293b; font-size: .8rem; text-transform: uppercase; letter-spacing: .06em; color: #64748b; }
.creds table { width: 100%; border-collapse: collapse; }
.creds td { padding: 10px 16px; border-bottom: 1px solid #1e293b; font-size: .85rem; }
.creds tr:last-child td { border: none; }
.creds .role { font-weight: 600; color: #d97706; }
.creds code { background: #1e293b; padding: 2px 8px; border-radius: 4px; color: #93c5fd; font-size: .8rem; }
.warning-box { background: #451a03; border: 1px solid #92400e; border-radius: 10px; padding: 16px; margin-top: 20px; font-size: .85rem; color: #fed7aa; }
.warning-box strong { color: #fb923c; }
.links { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-top: 20px; }
.links a { display: block; padding: 12px; background: #0f172a; border: 1px solid #334155; border-radius: 8px; text-align: center; color: #93c5fd; font-size: .85rem; text-decoration: none; transition: all .2s; }
.links a:hover { background: #1e293b; border-color: #1e40af; }
.divider { border: none; border-top: 1px solid #334155; margin: 24px 0; }
@media (max-width: 520px) { .grid-2 { grid-template-columns: 1fr; } .links { grid-template-columns: 1fr 1fr; } }
</style>
</head>
<body>
<div class="wrap">

    <div class="logo">
        <h1>🏠 <span>Estate</span>Hub</h1>
        <p>Database Installer &amp; Setup Wizard</p>
    </div>

    <?php if ($ran): ?>
    <!-- Results -->
    <div class="card">
        <h2><?= empty($errors) ? '🎉 Installation Complete' : '⚠️ Installation Errors' ?></h2>
        <div class="log">
            <?php foreach ($steps  as $s): ?><div class="step"><?= $s ?></div><?php endforeach; ?>
            <?php foreach ($errors as $e): ?><div class="error"><?= $e ?></div><?php endforeach; ?>
        </div>

        <?php if (empty($errors) && !empty($_POST['seed'])): ?>
        <div class="creds">
            <div class="creds-header">Demo Login Credentials</div>
            <table>
                <tr><td class="role">Admin</td> <td><code>admin@realestate.com</code></td> <td><code>admin123</code></td></tr>
                <tr><td class="role">Agent</td> <td><code>agent@realestate.com</code></td> <td><code>agent123</code></td></tr>
                <tr><td class="role">Agent 2</td><td><code>agent2@realestate.com</code></td><td><code>agent123</code></td></tr>
                <tr><td class="role">Buyer</td> <td><code>buyer@realestate.com</code></td> <td><code>buyer123</code></td></tr>
                <tr><td class="role">Buyer 2</td><td><code>buyer2@realestate.com</code></td><td><code>buyer123</code></td></tr>
            </table>
        </div>
        <?php endif; ?>

        <div class="links">
            <a href="<?= APP_URL ?>/">🏠 Homepage</a>
            <a href="<?= APP_URL ?>/auth/login.php">🔑 Login</a>
            <a href="<?= APP_URL ?>/admin/dashboard.php">⚙️ Admin</a>
        </div>

        <div class="warning-box">
            <strong>Security Notice:</strong> Delete or password-protect <code>install.php</code> immediately after setup to prevent unauthorized re-installation.
        </div>
    </div>

    <?php else: ?>
    <!-- Setup Form -->
    <div class="card">
        <h2>⚙️ Database Configuration</h2>
        <form method="POST">
            <div class="grid-2">
                <div class="form-group">
                    <label>MySQL Host</label>
                    <input type="text" name="db_host" value="sql211.infinityfree.com" required>
                </div>
                <div class="form-group">
                    <label>Database Name</label>
                    <input type="text" name="db_name" value="if0_41298992_realestate" required>
                </div>
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="db_user" value="if0_41298992" required>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="db_pass" value="HXbL8sI2jH4gEc8" placeholder="(blank for local)">
                </div>
            </div>

            <hr class="divider">

            <div class="form-group">
                <div class="checkbox-row">
                    <input type="checkbox" name="seed" id="seed" value="1" checked>
                    <label for="seed">Seed demo data — 5 users, 11 properties, 6 inquiries, notifications</label>
                </div>
            </div>

            <button type="submit" name="install" value="1" class="btn btn-primary">
                🚀 Run Installation
            </button>
        </form>

        <?php if (!empty($errors)): ?>
        <div style="margin-top:20px">
            <div class="log">
                <?php foreach ($errors as $e): ?><div class="error"><?= $e ?></div><?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>📋 What This Installer Does</h2>
        <ul style="list-style:disc;padding-left:20px;color:#94a3b8;line-height:2">
            <li>Creates the <code>real_estate_db</code> database (if it doesn't exist)</li>
            <li>Creates all 6 tables: <code>users, agent_profiles, properties, inquiries, saved_properties, notifications</code></li>
            <li>Creates performance indexes</li>
            <li>Creates upload directories (<code>assets/uploads/...</code>)</li>
            <li>Optionally seeds demo users, 11 sample properties across Mumbai &amp; Delhi, inquiries, saved properties, and notifications</li>
        </ul>
    </div>
    <?php endif; ?>

</div>
</body>
</html>
