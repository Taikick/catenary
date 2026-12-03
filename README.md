# Catenary

[![CI](https://github.com/Taikick/catenary/actions/workflows/ci.yml/badge.svg)](https://github.com/Taikick/catenary/actions/workflows/ci.yml)
[English](README.en.md)

PHPの配列や`iterable`を、型付きのメソッドチェーンで扱うためのライブラリです。値の変換・絞り込み・検索・集約に加え、値がない場合の処理を`Option`で表現できます。

**PHP 8.3以上・MITライセンス・実行時の外部依存なし。** PHPStanとPsalmの型推論をテストし、フレームワークに依存せず利用できます。

**最新リリース: `v0.3.0`（2026-11-25）。** 1.0前のAPIで、マイナーバージョンでは破壊的変更を行う場合があります。パッチバージョンでは互換性を維持します。Packagistには未登録のため、下記のVCS設定でタグ版を導入してください。旧名からの変更は[移行ガイド](docs/migration-to-catenary.md)を参照してください。

`main`には`v0.3.0`より後の未リリースの変更があります。該当する節には「未リリース」と明記しています。変更点の一覧は[CHANGELOG](CHANGELOG.md)を参照してください。

## 値を変換して絞り込む

```php
use Catenary\Vec;

$numbers = Vec::of(1, 2, 3, 4);

$result = $numbers
    ->filter(predicate: fn (int $number): bool => $number % 2 === 0)
    ->map(mapper: fn (int $number): int => $number * 10);

$result->toList();  // [20, 40]
$numbers->toList(); // [1, 2, 3, 4]：元の並びは変更しない

$total = $result->fold(initial: 0, reducer: fn (int $sum, int $number): int => $sum + $number);
// 60
```

`Vec`は順序を持つリストです。`map`は各値を変換し、`filter`は条件に合う値を残し、`fold`は初期値から一つの結果へ集約します。これらの操作は呼び出した時点で評価されます。配列やジェネレータから作るときは`Vec::fromIterable(items: $items)`を使います。入力のキーは捨て、0からの連続した添字になります。

| 型 | 扱うもの |
| --- | --- |
| `Vec<T>` | 即時評価する順序付きリスト。変換しても元のリストを変更しない。 |
| `Option<T>` | 値の存在・欠損。存在する`null`と値の欠損を区別する。 |
| `Dict<K, V>` | 挿入順を保持する辞書。整数キーと文字列キーを区別する。 |
| `Stream<T>` | 走査時に値を生成する遅延処理。必要な範囲だけ読み出せる。 |

## 検索と条件判定

```php
use Catenary\Vec;

$numbers = Vec::of(2, 5, 8);

$found = $numbers->find(predicate: fn (int $number): bool => $number > 5);
$found->getOrElse(fallback: fn (): int => 0); // 8

$numbers->any(predicate: fn (int $number): bool => $number > 10); // false
$numbers->every(predicate: fn (int $number): bool => $number > 0); // true
$numbers->last()->getOrThrow(); // 8
```

`find`は最初に一致した値を`Option`で返します。見つからなければ`None`です。`any`は一つでも条件を満たすか、`every`はすべて満たすかを判定し、結果が決まった時点で走査を止めます。空のリストでは`find`・`first`・`last`は`None`、`any`は`false`、`every`は`true`になり、判定コールバックは呼び出されません。

`first`・`last`・`at`は存在する`null`も保持します。`Vec::fromIterable(items: $vec)`へ既存の`Vec`を渡した場合は、そのインスタンスをそのまま返します。

## 集計・分類・並べ替え

未リリース：この節の操作は`main`にあり、最新タグ`v0.3.0`には含まれません。

```php
use Catenary\Vec;

$lines = Vec::of(
    ['sku' => 'A-1', 'category' => 'book', 'price' => 1200],
    ['sku' => 'B-7', 'category' => 'food', 'price' => 300],
    ['sku' => 'A-2', 'category' => 'book', 'price' => 800],
);

$lines->count(predicate: fn (array $line): bool => $line['price'] >= 800); // 2
$lines->map(mapper: fn (array $line): int => $line['price'])->sum();       // 2300

$byCategory = $lines->groupBy(keyOf: fn (array $line): string => $line['category']);
$byCategory->keys()->toList();                        // ['book', 'food']
$byCategory->get(key: 'book')->getOrThrow()->count(); // 2

$lines->minBy(keyOf: fn (array $line): int => $line['price'])->getOrThrow()['sku']; // 'B-7'
$lines->sortedBy(keyOf: fn (array $line): int => $line['price'])
    ->map(mapper: fn (array $line): string => $line['sku'])
    ->mkString(formatter: fn (string $sku): string => $sku, separator: ', '); // 'B-7, A-2, A-1'

Vec::of(3, 1, 3, 2, 1)->unique()->toList();                                           // [3, 1, 2]
Vec::of(1, 2, 3)->reduce(reducer: fn (int $a, int $b): int => $a * $b)->getOrThrow(); // 6
Vec::of(1, 2, 3)->zip(other: ['a', 'b'])->toList();                                   // [[1, 'a'], [2, 'b']]
Vec::of(1, 2, 5, 1)->takeWhile(predicate: fn (int $n): bool => $n < 3)->toList();     // [1, 2]
Vec::of(1, 2, 3)->reversed()->toList();                                               // [3, 2, 1]
Vec::of(1, '1')->contains(value: '1');                                                // true
Vec::of(1)->contains(value: '1');                                                     // false
```

`groupBy`は`Dict<グループキー, Vec<元の値>>`を返します。グループは最初に現れた順で、各グループ内も元の順序です。グループキーの整数`1`と文字列`'1'`は別のグループになります。

`sum()`はint/floatだけを加算し、空なら整数0、非数値なら`TypeError`です。`reduce`は初期値を使わず先頭の値から結合し、空のリストでは`None`を返します。`count`に述語を渡すと全件を一回ずつ判定し、引数なしなら従来どおり定数時間で要素数を返します。`mkString`は文字列化のコールバックを必須にします。

`sortedBy`・`minBy`・`maxBy`は、各値のキーを一回だけ計算します。数値キーは数値として、文字列キーはバイト列として比較します。そのため文字列の`'10'`は`'9'`より前になります。数値として並べる場合は数値のキーを返してください。数値と文字列が混在するキーは`TypeError`、`NAN`のキーは`InvalidArgumentException`です。`sortedBy`は同点の順序を保ち、`minBy`・`maxBy`は同点のうち最初の値を返します。比較処理を自分で書く場合は`sorted`を使います。

`unique()`は整数・文字列の値について、型を区別して最初の出現を残します。それ以外の型の値は`TypeError`になるため、キーを明示する`uniqueBy`を使います。`contains`は`===`で比較します。値オブジェクトを独自の等価判定で探す場合は`any`を使います。

`zip`は短い方の長さで終了し、相手のiterableをそれより先まで読みません。`takeWhile`は条件を満たす先頭の値を残し、`dropWhile`はそれを読み飛ばします。どちらも最初の不一致より後の値は判定しません。

## 値がない場合を扱う

```php
use Catenary\Option;
use Catenary\Vec;

$names = Vec::of(' Ada ', '', ' Grace ')
    ->map(mapper: 'trim')
    ->filterMap(mapper: fn (string $name) => $name === '' ? Option::none() : Option::some(value: $name))
    ->map(mapper: 'strtoupper');

$names->toList(); // ['ADA', 'GRACE']
$names->first()->getOrElse(fallback: fn (): string => 'UNKNOWN'); // 'ADA'

Option::some(value: null)->isSome();                         // true
Option::fromNullable(value: null)->isNone();                 // true
Option::some(value: 1)->map(mapper: fn () => null)->isSome();         // true
Option::some(value: 1)->mapNullable(mapper: fn () => null)->isNone();  // true
```

`filterMap`は、変換結果のうち`Some`の値だけをリストに残します。`Option::map`は変換後の`null`を値として保持し、`mapNullable`は`null`を欠損へ変えます。

欠損時に値用のコールバックは実行しません。`getOrElse`の代替処理は欠損時だけ実行します。`fold($ifNone, $ifSome)`は対応する一方だけを実行し、`getOrThrow`には必要時に例外を作る処理も渡せます。

以下の3メソッドは未リリースです（`main`にあり、`v0.3.0`には含まれません）。

```php
use Catenary\Option;

$email = Option::fromNullable(value: $row['email'] ?? null);

$email->getOrNull();                      // 値、または欠損時のnull
$email->getOrDefault(default: 'unknown'); // 値、または欠損時だけ既定値
$email->orElse(alternative: fn (): Option => Option::fromNullable(value: $row['contact'] ?? null));

Option::some(value: null)->getOrDefault(default: 'unknown'); // null：存在するnullは置き換えない
```

`getOrNull`は、nullableな引数やDTOへ値を渡す境界で使います。存在する`null`と欠損はどちらも`null`になるため、区別が必要な箇所では`fold`を使ってください。`getOrDefault`の既定値はcallableでも実行しません。`orElse`は欠損の場合だけ代わりの`Option`を評価します。

## キーを保って値を扱う

```php
use Catenary\Dict;

$labels = Dict::fromPairs(pairs: [[1, '整数のキー'], ['1', '文字列のキー'], ['memo', null]]);

$labels->get(key: 1)->getOrThrow();     // '整数のキー'
$labels->get(key: '1')->getOrThrow();   // '文字列のキー'
$labels->get(key: 'memo')->isSome();    // true
$labels->get(key: 'missing')->isNone(); // true

$updated = $labels->with(key: 'memo', value: '追記');
$labels->get(key: 'memo')->getOrThrow(); // null：元の辞書は変更しない
```

`Dict::fromPairs`と`Vec::keyBy`は重複キーを`InvalidArgumentException`で拒否します。上書きには`with`を使い、既存キーの位置は保ちます。走査と`toPairs()`は`[キー, 値]`の組を返すため、整数`1`と文字列`'1'`を混同しません。

### 配列から作る

未リリース：`fromArray`と組の検査は`main`にあり、`v0.3.0`には含まれません。

```php
use Catenary\Dict;

$prices = Dict::fromArray(array: ['apple' => 120, 'pear' => 90]);

$prices->get(key: 'apple')->getOrThrow(); // 120
$prices->toArray();                       // ['apple' => 120, 'pear' => 90]

Dict::fromArray(array: [10 => 'a'])->has(key: '10'); // false：配列の整数キーは整数キーのまま
```

`fromArray`はPHP配列のキーと値を一回の走査でそのまま取り込みます。組を作らないため、`fromPairs`より少ない処理で構築できます。PHPは配列へ書き込むときに`'1'`のような数値文字列キーを整数キーへ変えるため、`['1' => 'a']`は整数キー`1`を持つ辞書になります。文字列キー`'1'`が必要な辞書は`fromPairs`で作ります。

`fromPairs`と`flatMap`は、受け取った項目を実行時にも検査します。二要素の`[キー, 値]`でない配列は`InvalidArgumentException`、配列でない項目と、整数でも文字列でもないキーは`TypeError`です。要素が足りない組や余分な要素を持つ組を、推測で受け入れることはありません。

### 辞書の絞り込み・検索・集約・結合

以下の6メソッドは`v0.2.0`で追加しました。

```php
use Catenary\Dict;

$amounts = Dict::fromPairs(pairs: [[1, 100], ['1', 200], ['extra', 50]]);

$amounts->filter(predicate: fn (int $amount, int|string $key): bool => $amount >= 100)
    ->toPairs(); // [[1, 100], ['1', 200]]
$amounts->find(predicate: fn (int $amount, int|string $key): bool => $key === '1')
    ->getOrThrow(); // ['1', 200]：値だけでなくキーも保持
$amounts->any(predicate: fn (int $amount): bool => $amount > 150);   // true
$amounts->every(predicate: fn (int $amount): bool => $amount > 0);   // true
$amounts->fold(
    initial: 0,
    reducer: fn (int $total, int $amount, int|string $key): int => $total + $amount,
); // 350

$amounts->merge(other: Dict::fromPairs(pairs: [['1', 250], ['new', 75]]))
    ->toPairs(); // [[1, 100], ['1', 250], ['extra', 50], ['new', 75]]
```

述語には値・キーの順で渡し、`filter`は全件、`find`・`any`・`every`は結果が決まるまで挿入順に判定します。空の辞書ではそれぞれ空のDict・None・false・trueになり、述語を呼びません。`find`は`Option<array{K, V}>`を返し、nullの値が一致しても`Some([key, null])`として保持します。`fold`の第3引数はキーで、空なら初期値そのものを返します。

`merge`は型も同じキーを右側の値で上書きし、左側の既存位置を維持します。新しいキーは右側の順番で末尾へ追加し、元の辞書は両方とも変更しません。詳細な評価回数・型・計算量は[API契約](docs/contracts.md#dictキーの型を区別する辞書)を参照してください。

### 辞書の分類・展開・出力

以下の8項目は`v0.3.0`で追加・拡張しました。

```php
use Catenary\Dict;

$amounts = Dict::fromPairs(pairs: [['base', 100], ['extra', 50], ['refund', -20]]);

$amounts->groupBy(keyOf: fn (int $amount): string => $amount >= 0 ? 'income' : 'refund')
    ->get(key: 'income')->getOrThrow()->toPairs(); // [['base', 100], ['extra', 50]]
[$income, $refund] = $amounts->partition(predicate: fn (int $amount): bool => $amount >= 0);
$income->toPairs(); // [['base', 100], ['extra', 50]]
$refund->toPairs(); // [['refund', -20]]

$amounts->flatMap(mapper: fn (int $amount, string $key): array => [
    [$key, $amount],
    [$key . ':double', $amount * 2],
])->toPairs(); // [['base', 100], ['base:double', 200], ['extra', 50], ...]

$amounts->count(predicate: fn (int $amount): bool => $amount > 0); // 2
$amounts->sum(); // 130
$amounts->mkString(
    formatter: fn (int $amount, string $key): string => $key . '=' . $amount,
    separator: ', ',
    prefix: '[',
    suffix: ']',
); // '[base=100, extra=50, refund=-20]'
$amounts->toArray(); // ['base' => 100, 'extra' => 50, 'refund' => -20]
$amounts->getOrDefault(key: 'missing', default: 0); // 0

Dict::fromPairs(pairs: [['memo', null]])->getOrDefault(key: 'memo', default: '未登録'); // null
```

`groupBy`は`Dict<グループキー, Dict<元キー, 元値>>`を返します。グループは最初に現れた順で、各グループ内も元のキー・挿入順・nullを保持します。`partition`は合致・非合致の二つの辞書を返し、どちらもキーを失いません。各コールバックは値・キーの順で一件につき一回呼びます。

`flatMap`は、変換先の`[キー, 値]`の組を返す`iterable`を一段だけ即時展開します。組のリスト・ジェネレータ・Dictを返せます。連想配列そのものではなく、`[['key', $value]]`のように組を返してください。同じ型・値のキーが重複すると`InvalidArgumentException`になり、暗黙に上書きしません。

引数なしの`count()`とPHPの`count($dict)`は従来どおり全件数を定数時間で返します。述語付きでは全件を一回ずつ判定します。`sum()`はint/floatだけを挿入順に加算し、空なら整数0、非数値なら`TypeError`を送出します。数値文字列・bool・nullの暗黙変換はしません。整数の桁あふれでfloatになるため戻り型は`int|float`です。`mkString`は明示的な文字列化コールバックを必須にし、空ならprefixとsuffixだけを返します。

`toArray()`はキーの型を損なう変換を拒否します。たとえば文字列キー`'1'`はPHP配列では整数1になるため、単独でも`InvalidArgumentException`です。そうしたキーも扱う保存・通信には`toPairs()`を使います。`getOrDefault`は欠損時だけ既定値を返し、存在するnullはそのままです。既定値がcallableでも実行しません。遅延生成が必要なら従来の`get(...)->getOrElse(...)`を使います。

## 必要な分だけ生成する

```php
use Catenary\Stream;

$stream = Stream::fromFactory(factory: function (): Generator {
    for ($number = 0; ; ++$number) {
        yield $number;
    }
});

$snapshot = $stream
    ->map(mapper: fn (int $number): int => $number * 2)
    ->take(count: 3)
    ->toVec();

$snapshot->toList(); // [0, 2, 4]
```

生成処理は呼ばれるたびに新しい`iterable`を返します。作成済みジェネレータの使い回しはできません。終端操作ごとに走査が始まるため、副作用が再実行され、外部データが変われば結果も変わります。結果を再利用する場合は`toVec()`で一度リストにします。

`take(0)`は入力を開きません。`first`・`isEmpty`が確認するのは高々一つの**出力要素**です。前段の`filter`で多くの入力を読む場合があり、無限入力に一致がなければ終了しません。`fold`・`toVec`には有限の出力が必要です。入力資源の解放はジェネレータの`finally`で記述します。

以下の4メソッドは未リリースです（`main`にあり、`v0.3.0`には含まれません）。

```php
$stream->takeWhile(predicate: fn (int $number): bool => $number * $number < 50)
    ->toVec()->toList(); // [0, 1, 2, 3, 4, 5, 6, 7]

$stream->find(predicate: fn (int $number): bool => $number > 0 && $number % 7 === 0)
    ->getOrThrow(); // 7

$stream->chunk(size: 3)->take(count: 2)
    ->map(mapper: fn (Vec $chunk): array => $chunk->toList())
    ->toVec()->toList(); // [[0, 1, 2], [3, 4, 5]]
```

`takeWhile`は条件で無限の入力を区切れます。最初に不一致となった値は読みますが出力せず、それより先は読みません。`dropWhile`は先頭の合致する値を読み飛ばし、残りは判定せずに返します。`find`は最初に合致した出力で読取りを止めます。`chunk`は値を`Vec`にまとめ、満たされた時点で一つずつ返します。件数を区切って保存するような一括処理に使えます。

## JSONへ出力する

未リリース：この節の動作は`main`にあり、`v0.3.0`では`json_encode`の結果が`{}`になります。

```php
use Catenary\Dict;
use Catenary\Option;
use Catenary\Vec;

json_encode(Vec::of(1, 2));                                  // [1,2]
json_encode(Dict::fromArray(array: ['a' => 1]));             // {"a":1}
json_encode(Dict::fromArray(array: [10 => 'x', 20 => 'y'])); // {"10":"x","20":"y"}
json_encode(Dict::empty());                                  // {}
json_encode(Option::some(value: 5));                         // 5
json_encode(Option::none());                                 // null
```

`Vec`は空の場合も含めJSON配列、`Dict`は空の場合やキーが0・1・2の場合も含めJSONオブジェクトになります。`Option`は存在する値をその値として、欠損を`null`として出力します。JSONでは`Some(null)`と`None`を区別できません。

JSONオブジェクトのキーは文字列です。整数`1`と文字列`'1'`の両方を持つ`Dict`は衝突するため、`InvalidArgumentException`になります。NULバイトで始まるキーも、PHPがオブジェクトのメンバーとして出力できないため拒否します。これらのキーを損失なく出力するには`toPairs()`を使います。`Stream`は対象外です。`toVec()`で実体化してから出力してください。

## ドメインモデルで使う

`Vec`と`Dict`は`final`です。ドメインの集合は継承せず、包んで規則を持たせます。

```php
use Catenary\Option;
use Catenary\Vec;

final readonly class OrderLines
{
    /** @param Vec<OrderLine> $lines */
    private function __construct(private Vec $lines)
    {
    }

    public static function empty(): self
    {
        return new self(lines: Vec::empty());
    }

    public function add(OrderLine $line): self
    {
        if ($this->lines->any(predicate: fn (OrderLine $each): bool => $each->sku === $line->sku)) {
            throw new DomainException('The SKU is already in this order.');
        }
        return new self(lines: $this->lines->append(value: $line));
    }

    public function total(): int
    {
        return $this->lines->fold(
            initial: 0,
            reducer: fn (int $sum, OrderLine $line): int => $sum + $line->subtotal(),
        );
    }

    /** @return Option<OrderLine> */
    public function find(string $sku): Option
    {
        return $this->lines->find(predicate: fn (OrderLine $line): bool => $line->sku === $sku);
    }
}
```

- **規則は包む側に置く。** 重複の禁止や上限などの不変条件は、`Vec`を包むクラスのコンストラクタと変更メソッドで守ります。`Vec`自体は要素の内容を検査しません。
- **見つからない場合を`Option`で返す。** 利用側は`getOrThrow(fn () => new OrderLineNotFound(...))`で例外にするか、`getOrNull()`でnullableな境界へ渡すかを選べます。
- **境界では明示的に変換する。** 保存・応答・他ライブラリとの受渡しでは、`toList()`・`toArray()`・`toPairs()`でPHP配列へ変換します。
- **要素は不変の値にする。** コンテナの不変性は浅いため、要素には`readonly`な値オブジェクトを使います。
- **型は静的解析で確かめる。** 要素の型は実行時に検査しないので、利用先でもPHPStanまたはPsalmを有効にします。

この形の実行できる全体例は[examples/first-class-collection.php](examples/first-class-collection.php)と[examples/Ordering](examples/Ordering)にあります（未リリースの`groupBy`・`maxBy`・`sortedBy`も使っています）。

## 導入

利用先の`composer.json`にVCSリポジトリとタグ版の依存を追加します。既存の他の依存・repositories設定は維持してください。GitHubのタグ公開とPackagistへの登録は別の操作です。

```json
{
    "repositories": [
        {"type": "vcs", "url": "https://github.com/Taikick/catenary"}
    ],
    "require": {"catenary/collections": "^0.3.0"}
}
```

```sh
composer update catenary/collections --with-dependencies
```

`^0.3.0`は`0.3.0`以上・`0.4.0`未満の更新を許可します。suffixのない`v0.3.0`はComposerでは`stable`に分類されます。APIの互換性は[1.0前の方針](CONTRIBUTING.md#compatibility--互換性)に従います。更新した`composer.lock`をレビュー・保存し、配備には`composer install`を使います。旧パッケージを利用中の場合は[改名に伴う移行手順](docs/migration-to-catenary.md)に従ってください。

未リリースの変更を試す場合だけ`dev-main`を選び、利用先の`composer.lock`でレビュー済みコミットを固定してください。`main`にはタグ版より後の変更が入ります。

## 型・不変性・性能の契約

- 要素のジェネリクスはPHPStan・Psalmで確認します。PHP実行時に格納した全要素の型を検査する仕組みではありません。
- 不変性は浅いものです。格納構造は変更しませんが、要素内のオブジェクトや参照を再帰的に複製・凍結しません。
- `Vec`・`Dict`はPHP配列を利用します。`append`・`with`を大量に繰り返すより、一括構築に`fromIterable`・`fromPairs`を使うとコピーを抑えられます。
- 未リリース（`main`）の`Dict`は、値をPHP配列にそのキーのまま保持します。`v0.3.0`と比べ、測定した入力では保持メモリが減り、キー検索の時間が短くなりました。一方、`toPairs()`と走査は呼出しのたびに組を生成します。大きな辞書では、`get`・`mapValues`・`fold`・`toArray()`など組を作らない操作が適しています。測定条件と結果は[ベンチマーク](benchmarks/README.md)にあります。
- コールバックの例外はそのまま伝播します。評価時点・呼出し順序・キー・`null`の扱いも公開契約です。
- `Vec`を`foreach`で直接走査すると、値を一つずつイテレータ経由で受け取ります。件数の多いループでは、複製なしで返る`toList()`の配列を走査する方が処理が少なくなります。全件を処理するなら`Vec`、途中で打ち切る場合や全件を保持したくない場合は`Stream`が適しています。
- コールバックは厳密な型付けのコードから直接呼び出します。コールバックが`int`を宣言した引数に`'5'`が渡ると、変換せず`TypeError`になります。
- オブジェクトの`serialize()`結果は安定した保存形式として保証しません。保存や通信では、用途に合わせて値を明示的に変換してください。`v0.3.0`以前で`serialize()`した`Dict`は、未リリース（`main`）のコードでは復元できず`Error`になります。

詳細は[API契約と計算量](docs/contracts.md)に記載しています。

## 開発と検証

開発・テストにはGitでcloneした作業コピーを使います。配布archiveにはテスト・開発ツール・開発用lockfileを含めていません。開発ツールには新しいPHPパッチ版を使い、対応条件は`composer.json`で確認してください。

```sh
git clone https://github.com/Taikick/catenary.git
cd catenary
composer install
composer check
composer bench
```

`composer check`は実行テスト、PHPStan最大レベル、Psalmレベル1、型推論・不正な型の拒否、英日PHPDoc、PSR-12、実行例を検証します。CIはPHP 8.3・8.4・8.5、最小依存、開発依存なしの導入を検証対象にしています。全クラスと名前付き関数・メソッドの説明は英語と日本語の両方で保守します。

[開発・互換性方針](CONTRIBUTING.md) · [API契約](docs/contracts.md) · [ベンチマーク](benchmarks/README.md) · [実行例](examples/basic.php) · [ドメインモデルの例](examples/first-class-collection.php) · [移行ガイド](docs/migration-to-catenary.md) · [MITライセンス](LICENSE)
