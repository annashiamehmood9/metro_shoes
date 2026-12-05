-- Metro Shoes database schema (MySQL / MariaDB, InnoDB).
-- Money is stored as whole numbers of the smallest unit: paisa for PKR, pence for GBP.
-- Exchange rates are stored in hundredths (Rs 375.00 per GBP 1 = 37500).

CREATE TABLE settings (
  setting_key   VARCHAR(50)  NOT NULL PRIMARY KEY,
  setting_value VARCHAR(255) NOT NULL,
  updated_at    DATETIME     NULL
) ENGINE=InnoDB;

CREATE TABLE users (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  full_name      VARCHAR(100) NOT NULL,
  email          VARCHAR(190) NOT NULL UNIQUE,
  mobile         VARCHAR(20)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  region         CHAR(2)      NOT NULL,
  role           VARCHAR(20)  NOT NULL DEFAULT 'customer',
  email_verified TINYINT(1)   NOT NULL DEFAULT 0,
  verify_token   VARCHAR(64)  NULL,
  failed_logins  INT          NOT NULL DEFAULT 0,
  locked_until   DATETIME     NULL,
  reset_token    VARCHAR(64)  NULL,
  reset_expires  DATETIME     NULL,
  created_at     DATETIME     NOT NULL
) ENGINE=InnoDB;

CREATE TABLE addresses (
  id       INT AUTO_INCREMENT PRIMARY KEY,
  user_id  INT          NOT NULL,
  line1    VARCHAR(200) NOT NULL,
  city     VARCHAR(100) NOT NULL,
  province VARCHAR(60)  NULL,
  postcode VARCHAR(10)  NULL,
  country  VARCHAR(40)  NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE categories (
  id   INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE subcategories (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT         NOT NULL,
  name        VARCHAR(60) NOT NULL,
  FOREIGN KEY (category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE products (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  code             VARCHAR(20)  NOT NULL UNIQUE,
  name             VARCHAR(120) NOT NULL,
  subcategory_id   INT          NOT NULL,
  description      TEXT         NULL,
  image            VARCHAR(120) NULL,
  price_paisa      BIGINT       NOT NULL,
  sale_price_paisa BIGINT       NULL,
  colour_family    VARCHAR(40)  NULL,
  hidden           TINYINT(1)   NOT NULL DEFAULT 0,
  discontinued     TINYINT(1)   NOT NULL DEFAULT 0,
  pierced          TINYINT(1)   NOT NULL DEFAULT 0,
  created_at       DATETIME     NOT NULL,
  FOREIGN KEY (subcategory_id) REFERENCES subcategories(id)
) ENGINE=InnoDB;

CREATE TABLE variants (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT         NOT NULL,
  sku        VARCHAR(40) NOT NULL UNIQUE,
  size       VARCHAR(10) NULL,
  colour     VARCHAR(30) NOT NULL,
  material   VARCHAR(40) NULL,
  on_hand    INT         NOT NULL DEFAULT 0,
  reserved   INT         NOT NULL DEFAULT 0,
  CONSTRAINT chk_on_hand  CHECK (on_hand >= 0),
  CONSTRAINT chk_reserved CHECK (reserved >= 0),
  FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE stock_history (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  variant_id      INT          NOT NULL,
  created_at      DATETIME     NOT NULL,
  actor           VARCHAR(190) NOT NULL,
  event           VARCHAR(60)  NOT NULL,
  on_hand_change  INT          NOT NULL,
  reserved_change INT          NOT NULL,
  reason          VARCHAR(255) NULL,
  order_no        VARCHAR(20)  NULL,
  FOREIGN KEY (variant_id) REFERENCES variants(id)
) ENGINE=InnoDB;

CREATE TABLE carts (
  user_id    INT      NOT NULL PRIMARY KEY,
  data       TEXT     NOT NULL,
  updated_at DATETIME NOT NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE wishlist (
  user_id    INT NOT NULL,
  product_id INT NOT NULL,
  PRIMARY KEY (user_id, product_id),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE promo_codes (
  code            VARCHAR(20) NOT NULL PRIMARY KEY,
  kind            VARCHAR(10) NOT NULL,             -- 'percent' or 'fixed'
  value           BIGINT      NOT NULL,             -- percent, or paisa for a fixed amount
  starts          DATE        NOT NULL,
  ends            DATE        NOT NULL,
  min_spend_paisa BIGINT      NOT NULL DEFAULT 0,
  total_limit     INT         NULL,
  per_customer    INT         NULL,
  used            INT         NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE order_counters (
  day     CHAR(8) NOT NULL PRIMARY KEY,
  last_no INT     NOT NULL
) ENGINE=InnoDB;

CREATE TABLE orders (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  order_no        VARCHAR(20)  NOT NULL UNIQUE,
  user_id         INT          NOT NULL,
  region          CHAR(2)      NOT NULL,
  currency        CHAR(3)      NOT NULL,
  fx_rate_h       INT          NOT NULL,             -- rate locked for this order, in hundredths
  status          VARCHAR(30)  NOT NULL,
  payment_method  VARCHAR(10)  NOT NULL,
  payment_token   VARCHAR(64)  NULL,
  card_last4      CHAR(4)      NULL,
  promo_code      VARCHAR(20)  NULL,
  address         VARCHAR(400) NOT NULL,
  goods           BIGINT       NOT NULL,             -- amounts in the order currency's smallest unit
  discounts       BIGINT       NOT NULL,
  delivery        BIGINT       NOT NULL,
  cod_fee         BIGINT       NOT NULL DEFAULT 0,
  total           BIGINT       NOT NULL,
  tax             BIGINT       NOT NULL,
  courier         VARCHAR(60)  NULL,
  tracking_no     VARCHAR(60)  NULL,
  failed_attempts INT          NOT NULL DEFAULT 0,
  placed_at       DATETIME     NOT NULL,
  confirmed_at    DATETIME     NULL,
  paid_at         DATETIME     NULL,
  delivered_at    DATETIME     NULL,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  order_id   INT          NOT NULL,
  variant_id INT          NOT NULL,
  name       VARCHAR(160) NOT NULL,
  qty        INT          NOT NULL,
  unit_price BIGINT       NOT NULL,
  is_sale    TINYINT(1)   NOT NULL,
  category   VARCHAR(50)  NOT NULL,
  picked     TINYINT(1)   NOT NULL DEFAULT 0,
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (variant_id) REFERENCES variants(id)
) ENGINE=InnoDB;

CREATE TABLE order_status_log (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  order_id   INT          NOT NULL,
  status     VARCHAR(30)  NOT NULL,
  staff      VARCHAR(190) NOT NULL,
  created_at DATETIME     NOT NULL,
  note       VARCHAR(255) NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;

CREATE TABLE contact_attempts (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  order_id   INT          NOT NULL,
  created_at DATETIME     NOT NULL,
  method     VARCHAR(10)  NOT NULL,
  outcome    VARCHAR(30)  NOT NULL,
  notes      VARCHAR(500) NULL,
  staff      VARCHAR(190) NOT NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;

CREATE TABLE return_requests (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  order_id        INT          NOT NULL,
  item_id         INT          NOT NULL UNIQUE,      -- one return per order line
  reason          VARCHAR(300) NOT NULL,
  status          VARCHAR(20)  NOT NULL,
  item_condition  VARCHAR(30)  NULL,
  refund_type     VARCHAR(40)  NOT NULL,
  refund_delivery TINYINT(1)   NOT NULL DEFAULT 0,
  requested_at    DATETIME     NOT NULL,
  received_at     DATETIME     NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (item_id) REFERENCES order_items(id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT          NULL,
  channel    VARCHAR(10)  NOT NULL,
  message    VARCHAR(500) NOT NULL,
  created_at DATETIME     NOT NULL,
  audience   VARCHAR(10)  NOT NULL DEFAULT 'customer'
) ENGINE=InnoDB;

CREATE TABLE error_log (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME     NOT NULL,
  level      VARCHAR(10)  NOT NULL,
  route      VARCHAR(255) NOT NULL,
  user_id    INT          NULL,
  message    TEXT         NOT NULL,
  trace      TEXT         NULL,
  context    TEXT         NULL
) ENGINE=InnoDB;
