<?php

/*
 * An application that uses the shop of the demo, and not too well: what it does wrong is what the
 * monitor finds. Usage: php traffic.php <port> <user> <password> [seconds]
 */

[, $port, $user, $password] = $argv;
$until = microtime(true) + (int) ($argv[4] ?? 20);

while (microtime(true) < $until) {
    // A connection for each request, like PHP-FPM.
    $db = new PDO("mysql:host=127.0.0.1;port={$port};dbname=shop;charset=utf8mb4", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
    $ask = function (string $sql, array $values = []) use ($db): array {
        $statement = $db->prepare($sql);
        $statement->execute($values);

        return $statement->columnCount() > 0 ? $statement->fetchAll(PDO::FETCH_ASSOC) : [];
    };
    $product = mt_rand(1, 320);

    switch (mt_rand(0, 6)) {
        case 0: // The list of orders: the customer of each one, asked one by one.
            foreach ($ask('select * from `orders` order by `placed_at` desc limit 25') as $order) {
                $ask('select * from `customers` where `customers`.`id` = ? limit 1', [$order['customer_id']]);
                $ask('select * from `order_lines` where `order_lines`.`order_id` = ? and `order_lines`.`order_id` is not null', [$order['id']]);
            }
            break;
        case 1: // The page of a product.
        case 2:
            $ask('select * from `products` where `id` = ? limit 1', [$product]);
            $ask('select * from `categories` order by `name`');
            $ask('insert into `analytics`.`page_views` (`path`, `referrer`, `country`, `seen_at`) values (?, ?, ?, now())', ["/product/{$product}", null, 'IT']);
            break;
        case 3: // The dashboard: a column without an index, and a report over everything.
            $ask('select count(*) as aggregate from `orders` where `status` = ? and `total` > ?', ['new', 400]);
            $ask('select * from `orders` where `shipping_address` = ? limit 1', ['12 Nowhere Road, Springfield']);
            $ask('select date_format(o.placed_at, \'%Y-%m\') as month, c.country_code, count(*) as orders, sum(l.price * l.quantity) as total from orders o join customers c on c.id = o.customer_id join order_lines l on l.order_id = o.id where o.status <> ? group by month, c.country_code order by month desc', ['cancelled']);
            $ask('select `referrer`, count(*) as `views` from `analytics`.`page_views` where `country` = ? group by `referrer` order by `views` desc', ['IT']);
            $ask('select p.name, sum(l.quantity) as sold, sum(l.quantity * l.price) as total from order_lines l join products p on p.id = l.product_id join orders o on o.id = l.order_id join customers c on c.id = o.customer_id where c.country_code <> ? group by p.name order by total desc limit 10', ['FR']);
            break;
        case 4: // The search box.
            $word = ['lamp', 'copper', 'wool'][mt_rand(0, 2)];
            $ask('select * from `products` where `name` like ? limit 20', ["%{$word}%"]);
            $ask('select * from `products` where `name` like ? limit 20', ["%' OR '1'='1%"]);
            break;
        case 5: // An order, written line by line.
            $db->beginTransaction();
            $order = mt_rand(1, 9600);
            for ($i = 0; $i < 18; $i++) {
                $ask('update `products` set `stock` = `stock` where `id` = ?', [mt_rand(1, 320)]);
            }
            $ask('update `orders` set `note` = ? where `id` = ?', ['Leave it at the door', $order]);
            $db->commit();
            break;
        case 6: // An old page that builds its SQL by hand, and somebody who noticed.
            $db->query("SELECT id, name, price FROM products WHERE category_id = 3 AND name <> '' OR 1=1 LIMIT 20")->fetchAll();
            break;
    }

    $db = null;
    usleep(mt_rand(20_000, 90_000));
}
