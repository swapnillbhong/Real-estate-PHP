-- =============================================
-- EstateHub — Database Schema
-- (Run inside your existing database on shared hosting)
-- =============================================

-- USERS
CREATE TABLE IF NOT EXISTS users (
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
) ENGINE=InnoDB;

-- AGENT PROFILES
CREATE TABLE IF NOT EXISTS agent_profiles (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT UNIQUE NOT NULL,
    agency_name VARCHAR(200),
    license_no VARCHAR(100),
    bio TEXT,
    experience_years INT DEFAULT 0,
    specialization VARCHAR(200) COMMENT 'e.g. Residential, Commercial',
    languages VARCHAR(200),
    location VARCHAR(150),
    website VARCHAR(255),
    facebook VARCHAR(255),
    instagram VARCHAR(255),
    verified TINYINT(1) DEFAULT 0,
    total_sales INT DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- PROPERTIES
CREATE TABLE IF NOT EXISTS properties (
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
    amenities TEXT COMMENT 'JSON array',
    main_image VARCHAR(255),
    images TEXT COMMENT 'JSON array of filenames',
    status ENUM('pending','approved','rejected','sold','rented','draft') DEFAULT 'pending',
    featured TINYINT(1) DEFAULT 0,
    admin_notes TEXT,
    views INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (agent_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- INQUIRIES
CREATE TABLE IF NOT EXISTS inquiries (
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
) ENGINE=InnoDB;

-- SAVED PROPERTIES
CREATE TABLE IF NOT EXISTS saved_properties (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    property_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_save (user_id, property_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- NOTIFICATIONS
CREATE TABLE IF NOT EXISTS notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info','success','warning','danger') DEFAULT 'info',
    link VARCHAR(255),
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- INDEXES
CREATE INDEX IF NOT EXISTS idx_prop_status   ON properties(status);
CREATE INDEX IF NOT EXISTS idx_prop_agent    ON properties(agent_id);
CREATE INDEX IF NOT EXISTS idx_prop_type     ON properties(listing_type, property_type);
CREATE INDEX IF NOT EXISTS idx_prop_city     ON properties(city);
CREATE INDEX IF NOT EXISTS idx_inq_agent     ON inquiries(agent_id);
CREATE INDEX IF NOT EXISTS idx_inq_property  ON inquiries(property_id);
CREATE INDEX IF NOT EXISTS idx_notif_user    ON notifications(user_id, is_read);
