<?php
// Трейт: "у объекта есть дата создания". Подключим и к Post, и к Comment.
trait Timestampable {
    public $createdAt;

    public function initTimestamp() {
        $this->createdAt = date("d.m.Y H:i");
    }
}

// Контракт: всё, что выводится на странице, обязано иметь render()
interface Renderable {
    public function render();
}

class User {
    public $name;

    public function __construct($name) {
        $this->name = trim($name) !== "" ? trim($name) : "Гость";
    }

    public function getRole() { return "Автор"; }
    public function canDelete() { return false; }
}

class Admin extends User {
    public function getRole() { return "Администратор"; }
    public function canDelete() { return true; }
}

    class Comment implements Renderable {
    use Timestampable;

    public $author;
    public $text;

    public function __construct($author, $text) {
        $this->author = $author;
        $this->text   = $text;
        $this->initTimestamp();
    }

    public function render() {
        $a = htmlspecialchars($this->author);
        $t = nl2br(htmlspecialchars($this->text));
        return "<div class='comment'><b>$a</b> "
            . "<small>({$this->createdAt})</small><br>$t</div>";
    }
}

class Post implements Renderable {
    use Timestampable;

    public $id;
    public $author;
    public $title;
    public $text;
    private $comments = [];// массив объектов Comment

    public $likes = 0;

    public function __construct($id, $author, $title, $text, $likes = 0) {
        $this->id     = $id;
        $this->author = $author;
        $this->title  = $title;
        $this->text   = $text;
        $this->likes   = $likes;
        $this->initTimestamp();
    }

    public function addComment(Comment $c) {
        $this->comments[] = $c;
    }

    public function like()
    {
        $this->likes++;
    }

    public function getComments() {
        return $this->comments;
    }

    public function commentsCount() {
        return count($this->comments);
    }

    public function render() {
        $t = htmlspecialchars($this->title);
        $a = htmlspecialchars($this->author);
        $x = nl2br(htmlspecialchars($this->text));
        $l = (int)$this->likes;

        $html  = "<div class='post'><h2>$t</h2>";
        $html .= "<small>$a • {$this->createdAt} • "
            . "комментариев: {$this->commentsCount()}</small>";
        $html .= "<p>$x</p>";
        $html .= "<a href='?like={$this->id}'>❤ $l</a></div>";

        return $html;
    }
}

class Blog {
    private $posts = [];
    private $file = "blog.json";

    public function addPost(Post $p) {
        // новые посты — в начало списка
        array_unshift($this->posts, $p);
    }

    public function all() { return $this->posts; }

    public function nextId() {
        $max = 0;
        foreach ($this->posts as $p) {
            if ($p->id > $max) $max = $p->id;
        }
        return $max + 1;
    }

    public function findPost($id) {
        foreach ($this->posts as $p) {
            if ($p->id === $id) return $p;
        }
        return null;
    }

    public function removePost($id) {
        $this->posts = array_values(array_filter(
            $this->posts, fn($p) => $p->id !== $id
        ));
    }

    public function save() {
        $data = [];
        foreach ($this->posts as $p) {
            $comments = [];
            foreach ($p->getComments() as $c) {
                $comments[] = ["author" => $c->author, "text" => $c->text,
                    "createdAt" => $c->createdAt];
            }
            $data[] = ["id" => $p->id, "author" => $p->author,
                "title" => $p->title, "text" => $p->text,
                "createdAt" => $p->createdAt, "comments" => $comments, 'likes' => $p->likes];
        }
        file_put_contents($this->file,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function load() {
        if (!file_exists($this->file)) return;
        $data = json_decode(file_get_contents($this->file), true);
        foreach ($data ?? [] as $a) {
            $p = new Post($a["id"], $a["author"], $a["title"], $a["text"], $a["likes"] ?? 0);
            $p->createdAt = $a["createdAt"];   // восстанавливаем дату
            foreach ($a["comments"] ?? [] as $ca) {
                $c = new Comment($ca["author"], $ca["text"]);
                $c->createdAt = $ca["createdAt"];
                $p->addComment($c);
            }
                $this->posts[] = $p;
        }
    }
}

$blog = new Blog();
$blog->load();


$isAdmin = ($_GET["role"] ?? "") === "admin";
$user = $isAdmin
    ? new Admin($_POST["name"] ?? "Админ")
    : new User($_POST["name"] ?? "");
$redirectUrl = $isAdmin ? "index.php?role=admin" : "index.php";

if (isset($_GET['like'])) {
    $post = $blog->findPost((int)$_GET['like']);
    if ($post) {
        $post->like();
        $blog->save();
    }
    header("Location: $redirectUrl");
    exit;
}

// новый пост
if (isset($_POST["title"], $_POST["text"])) {
    if (trim($_POST["title"]) !== "" && trim($_POST["text"]) !== "") {
        // Создаём объект User — пустое имя само превратится в «Гость»
        $author = $isAdmin ? new Admin($_POST["name"] ?? "Админ") : new User($_POST["name"] ?? "");
        $blog->addPost(new Post(
            $blog->nextId(),
            $author->name,
            trim($_POST["title"]),
            trim($_POST["text"])
        ));
        $blog->save();
    }
    header("Location: $redirectUrl");
    exit;
}

// новый комментарий к посту
if (isset($_POST["comment_text"], $_POST["post_id"])) {
    $post = $blog->findPost((int)$_POST["post_id"]);
    if ($post && trim($_POST["comment_text"]) !== "") {
        // Используем User для получения имени (или «Гость», если поле пустое)
        $commentator = $isAdmin ? new Admin($_POST["name"] ?? "Админ") : new User($_POST["name"] ?? "");
        $post->addComment(new Comment($commentator->name, trim($_POST["comment_text"])));
        $blog->save();
    }
    header("Location: $redirectUrl");
    exit;
}

// удаление поста — ТОЛЬКО администратор
if (isset($_GET["delete"]) && $user->canDelete()) {
    $blog->removePost((int)$_GET["delete"]);
    $blog->save();
    header("Location: index.php?role=admin"); exit;
}

?>

<!DOCTYPE html>
<html lang="ru"><head>
    <meta charset="UTF-8"><title>Мини-блог</title>
    <style>
        body { font-family: sans-serif; max-width: 700px; margin: 30px auto; }
        .post { border: 1px solid #ddd; border-radius: 10px; padding: 12px 18px; margin: 14px 0; }
        .comment { background: #f6f0e7; border-radius: 8px; padding: 8px 12px; margin: 6px 0; }
        form { background: #fbeee0; padding: 12px; border-radius: 8px; margin: 10px 0; }
        textarea, input[type=text] { width: 95%; margin: 4px 0; }
    </style>
</head><body>
<h1>Мини-блог</h1>
<p>Вы вошли как: <b><?= $user->name ?></b> (<?= $user->getRole() ?>)
    | <a href="?role=admin">войти как админ</a>
    | <a href="./">войти как автор</a></p>

<form method="post">
    <b>Новый пост</b><br>
    <input type="text" name="name" placeholder="Ваше имя"><br>
    <input type="text" name="title" placeholder="Заголовок" required><br>
    <textarea name="text" rows="3" placeholder="Текст поста" required></textarea><br>
    <button>Опубликовать</button>
</form>

<?php foreach ($blog->all() as $post): ?>
    <?= $post->render() ?>

    <?php foreach ($post->getComments() as $c): ?>
        <?= $c->render() ?>
    <?php endforeach; ?>

    <form method="post">
        <input type="hidden" name="post_id" value="<?= $post->id ?>">
        <input type="text" name="name" placeholder="Ваше имя">
        <input type="text" name="comment_text" placeholder="Ваш комментарий..." required>
        <button>Отправить</button>
    </form>

    <?php if ($user->canDelete()): ?>
        <a href="?role=admin&delete=<?= $post->id ?>">🗑 Удалить пост</a>
    <?php endif; ?>
<?php endforeach; ?>
</body></html>
