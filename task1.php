<?php

interface Renderable {
    public function render($i);   // вернуть HTML-код карточки
}
abstract class MediaItem {
    public $title;
    public $year;

    public $isBorrowed = false;

    public function __construct($title, $year) {
        $this->title = $title;
        $this->year  = (int)$year;
    }

    // каждый потомок обязан назвать свой тип ("Книга", "Журнал"...)
    abstract public function getType();

    // общая логика поиска: ищем подстроку в названии (без учёта регистра)
    public function matches($query) {
        return $query === ""
            || mb_stripos($this->title, $query) !== false;
    }

    public function toggleBorrow()
    {
        $this->isBorrowed = !$this->isBorrowed;
    }

    // возраст издания — общий метод для всех потомков
    public function getAge() {
        return (int)date("Y") - $this->year;
    }

    protected function renderBorrowBlock($i) {
        $badge = $this->isBorrowed ? " <span class='badge'>(на руках)</span>" : "";
        $linkText = $this->isBorrowed ? "Вернуть" : "Выдать";

        return "$badge <a class='borrow-link' href='?borrow=$i'>$linkText</a>";
    }
}

class Book extends MediaItem implements Renderable {
    public $author;

    public function __construct($title, $year, $author) {
        parent::__construct($title, $year);
        $this->author = $author;
    }



    public function getType() { return "Книга"; }

    public function matches($query) {
        // книга ищется ещё и по автору
        return parent::matches($query)
            || mb_stripos($this->author, $query) !== false;
    }

    public function render($i = 0) {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $cls = $this->isBorrowed ? "card-item borrowed" : "card-item";

        return "<div class='$cls'><b>📕 $t</b>" . $this->renderBorrowBlock($i) . "<br>"
                . "{$this->getType()} • $a • {$this->year} г. <br>"
                . "<small>Возраст издания: {$this->getAge()} лет</small></div>";
    }

}

class Magazine extends MediaItem implements Renderable {
    public $number;

    public function __construct($title, $year, $number) {
        parent::__construct($title, $year);
        $this->number = (int)$number;
    }

    public function getType() { return "Журнал"; }

    public function render($i = 0) {
        $t = htmlspecialchars($this->title);
        $cls = $this->isBorrowed ? "card-item borrowed" : "card-item";

        return "<div class='$cls'><b>📰 $t</b>" . $this->renderBorrowBlock($i) . "<br>"
                . "{$this->getType()} • №{$this->number} • {$this->year} г.</div>";
    }
}

class Dvd extends MediaItem implements Renderable {
    public $duration;

    public function __construct($title, $year, $duration) {
        parent::__construct($title, $year);
        $this->duration = (int)$duration;
    }

    public function getType() {
        return "DVD";
    }

    public function render($i = 0) {
        $t = htmlspecialchars($this->title);
        $cls = $this->isBorrowed ? "card-item borrowed" : "card-item";

        return "<div class='$cls'><b>🎬 $t</b>" . $this->renderBorrowBlock($i) . "<br>"
                . "{$this->getType()} • {$this->year} г. • {$this->duration} мин.<br>"
                . "<small>Возраст издания: {$this->getAge()} лет</small></div>";
    }
}

class Library {
    private $items = [];
    private $file = "library.json";

    public function add(MediaItem $item) {
        $this->items[] = $item;
    }

    public function toggleBorrow($index) {
        if (isset($this->items[$index])) {
            $this->items[$index]->toggleBorrow();
        }
    }

    // поиск: возвращает только подходящие издания
    public function search($query) {
        $result = [];
        foreach ($this->items as $i => $item) {
            if ($item->matches(trim($query))) {
                $result[$i] = $item;
            }
        }
        return $result;
    }

    public function count() {
        return count($this->items);
    }

    public function save() {
        $data = [];
        foreach ($this->items as $item) {
            $data[] = $this->itemToArray($item);
        }
        file_put_contents($this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $item = null;
            // по полю "type" понимаем, объект какого класса создать
            if ($a["type"] === "book") {
                $item = new Book($a["title"], $a["year"], $a["author"]);
            } elseif ($a["type"] === "magazine") {
                $item = new Magazine($a["title"], $a["year"], $a["number"]);
            } elseif ($a["type"] === "dvd") {
                $item = new Dvd($a["title"], $a["year"], $a["duration"]);
            }

            if ($item !== null) {
                $item->isBorrowed = (bool)($a["isBorrowed"] ?? false);
                $this->items[] = $item;
            }
        }
    }

    private function itemToArray(MediaItem $item) {
        if ($item instanceof Book) {
            return ["type" => "book", "title" => $item->title,
                "year" => $item->year, "author" => $item->author, "isBorrowed" => $item->isBorrowed];
        }
        if($item instanceof Dvd) {
            return ["type"=> "dvd", "title"=> $item->title, "year"=> $item->year, "duration" => $item->duration, "isBorrowed" => $item->isBorrowed
            ];
        }
        return ["type" => "magazine", "title" => $item->title,
            "year" => $item->year, "number" => $item->number, "isBorrowed" => $item->isBorrowed];
    }
}

$lib = new Library();
$lib->load();

if (isset($_GET["borrow"])) {
    $lib->toggleBorrow((int)$_GET["borrow"]);
    $lib->save();
    $redirect = "index.php" . (isset($_GET["q"]) ? "?q=" . urlencode($_GET["q"]) : "");
    header("Location: $redirect");
    exit;
}

// добавление издания
if (isset($_POST["title"], $_POST["year"], $_POST["kind"])) {
    $title = trim($_POST["title"]);
    $year  = (int)$_POST["year"];

    if ($title !== "" && $year > 1400 && $year <= (int)date("Y")) {
        if ($_POST["kind"] === "book") {
            $lib->add(new Book($title, $year, trim($_POST["author"] ?? "")));
        } elseif ($_POST["kind"] === "magazine") {
            $lib->add(new Magazine($title, $year, (int)($_POST["number"] ?? 0)));
        } else{
            $lib->add(new Dvd($title, $year, (int)($_POST["duration"] ?? 0)));
        }
        $lib->save();
        header("Location: index.php");
        exit;
    }
}

// поисковый запрос (может быть пустым — тогда показываем всё)
$query   = $_GET["q"] ?? "";
$found   = $lib->search($query);

?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8"><title>Библиотека</title>
    <style>
        body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
        .card-item.borrowed { background: #e5e7eb; color: #4b5563; }
        .card-item { border: 1px solid #ccc; border-radius: 8px;
            padding: 10px 14px; margin: 8px 0; }
        form { margin: 14px 0; padding: 12px; background: #eef2fb; border-radius: 8px; }
    </style>
</head>
<body>
<h1>Электронная библиотека</h1>

<form method="get">
    <input type="text" name="q" placeholder="Поиск по названию или автору..."
           value="<?= htmlspecialchars($query) ?>">
    <button>Найти</button>
</form>

<form method="post">
    <b>Добавить издание:</b><br>
    <select name="kind">
        <option value="book">Книга</option>
        <option value="magazine">Журнал</option>
        <option value="dvd">DVD</option>
    </select>
    <input type="text" name="title" placeholder="Название" required>
    <input type="number" name="year" placeholder="Год" required>
    <input type="text" name="author" placeholder="Автор (для книги)">
    <input type="number" name="number" placeholder="Номер (для журнала)">
    <input type="number" name="duration" placeholder="Длительность (для DVD)">
    <button>Добавить</button>
</form>

<p>Найдено изданий: <b><?= count($found) ?></b>
    (всего в библиотеке: <?= $lib->count() ?>)</p>

<?php foreach ($found as $i => $item): ?>
    <?= $item->render($i) ?>
<?php endforeach; ?>
</body></html>
