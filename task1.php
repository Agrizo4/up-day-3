<?php
class Task {
    public $id;
    public $title;

    public $priority;

    public $date;
    public $done = false;   // по умолчанию задача не выполнена

    public function __construct($id, $title, $priority, $date = null) {
        $this->id    = $id;
        $this->title = $title;
        $this->priority = $priority;
        $this->date= $date ?? date("d.m.Y H:i");
    }

    // переключить статус "выполнено / не выполнено"
    public function toggle() {
        $this->done = !$this->done;
    }

    // превратить объект в массив (понадобится для сохранения в файл)
    public function toArray() {
        return [
            "id"    => $this->id,
            "title" => $this->title,
            "done"  => $this->done,
            'priority' => $this->priority,
            'date'  => $this->date
        ];
    }

    // восстановить объект из массива (статический метод-фабрика)
    public static function fromArray($a) {
        $task = new Task($a["id"], $a["title"], $a["priority"], $a["date"] ?? null);
        $task->done = $a["done"];
        return $task;
    }
}

class TaskList {
    private $tasks = [];              // массив объектов Task
    private $file = "tasks.json";     // файл-хранилище

    public function add(Task $t) {
        $this->tasks[] = $t;
    }

    public function all() {
        $sortArr = $this->tasks;
        usort($sortArr, function($a, $b) {
            if($a->done !== $b->done) {
                return $a->done <=> $b->done;
            }
            if(!$a->done){
                $aImp = ($a->priority === 'yes');
                $bImp = ($b->priority === 'yes');

                return $bImp <=> $aImp;
            }

            return 0;
        });
        return $sortArr;
    }

    public function countDone()
    {
        $done = 0;
        foreach ($this->tasks as $task) {
            if($task->done) {
                $done++;
            }
        }
        return $done;
    }

    // id для новой задачи: максимальный существующий + 1
    public function nextId() {
        $max = 0;
        foreach ($this->tasks as $t) {
            if ($t->id > $max) $max = $t->id;
        }
        return $max + 1;
    }

    public function find($id) {
        foreach ($this->tasks as $t) {
            if ($t->id === $id) return $t;
        }
        return null;
    }

    public function remove($id) {
        $this->tasks = array_values(array_filter(
            $this->tasks,
            fn($t) => $t->id !== $id
        ));
    }

    public function filter($mode) {
        $sorted = $this->all();

        if ($mode === "done") {
            return array_filter($sorted, fn($t) => $t->done);
        }
        if ($mode === "active") {
            return array_filter($sorted, fn($t) => !$t->done);
        }
        return $sorted;
    }

    public function save() {
        $data = [];
        foreach ($this->tasks as $t) {
            $data[] = $t->toArray();
        }
        file_put_contents(
            $this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
    }

    public function load()
    {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $this->tasks[] = Task::fromArray($a);
        }
    }
}

$list = new TaskList();
$list->load();

// 1. Добавление задачи (форма отправлена методом POST)
if (isset($_POST["title"]) && trim($_POST["title"]) !== "" && isset($_POST["priority"])) {
    $list->add(new Task($list->nextId(), trim($_POST["title"]), $_POST["priority"]));
    $list->save();
    header("Location: index.php");   // перезагрузка, чтобы форма не отправилась повторно
    exit;
}

// 2. Переключение статуса (ссылка ?toggle=ID)
if (isset($_GET["toggle"])) {
    $task = $list->find((int)$_GET["toggle"]);
    if ($task) {
        $task->toggle();
        $list->save();
    }
    header("Location: index.php");
    exit;
}

// 3. Удаление (ссылка ?delete=ID)
if (isset($_GET["delete"])) {
    $list->remove((int)$_GET["delete"]);
    $list->save();
    header("Location: index.php");
    exit;
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Мой список задач</title>
    <style>
        body { font-family: sans-serif; max-width: 600px; margin: 30px auto; }
        .done { text-decoration: line-through; color: gray; }
        li { margin: 6px 0; }
        a { color: #047857; text-decoration: none; margin-left: 8px; }
    </style>
</head>
<body>
<h1>Мой список задач</h1>
<?php
    $allCount = count($list->all());
    $done = $list->countDone();
    $last = $allCount - $done;
    $filter =  $_GET['filter'] ?? 'all';

echo "Всего задач: $allCount, выполнено: $done, осталось: $last"
?>
<form method="post">
    <label for="newTask">Новая задача</label>
    <input type="text" id='newTask' name="title" placeholder="Новая задача..." required>
    <label for="priority">Важность</label>
    <select name="priority" id="priority">
        <option value="no" selected>Нет</option>
        <option value="yes">Да</option>
    </select>
    <button type="submit">Добавить</button>
</form>
<ul>
    <div>
        <a href="?filter=all">Все</a>
        <a href="?filter=active">Активные</a>
        <a href="?filter=done">Выполненные </a>
    </div>
    <?php foreach ($list->filter($filter) as $t): ?>
        <li class="<?= $t->done ? 'done' : '' ?>">
            <?= $t->priority === 'yes' ? '🔥' : '' ?>
            <?= htmlspecialchars($t->title) ?>
            <a href="?toggle=<?= $t->id ?>&filter=<?= htmlspecialchars($filter) ?>">✓</a>
            <a href="?delete=<?= $t->id ?>&filter=<?= htmlspecialchars($filter) ?>">✖</a>
        </li>
        <p style="color: gray"><?= htmlspecialchars($t->date) ?></p>
    <?php endforeach; ?>
</ul>

<?php if (count($list->all()) === 0): ?>
    <p>Пока задач нет. Добавьте первую!</p>
<?php endif; ?>
</body>
</html>