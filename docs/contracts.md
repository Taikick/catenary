# API契約と計算量

Catenaryは、PHPでコレクションの変換・検索・集約と、値の存在・欠損を扱うライブラリです。公開クラスの名前空間は`Catenary`です。`Internal`以下は拡張用の公開APIではありません。
Public classes live in `Catenary`. `Internal` is not a supported extension API.

## 型・所有・評価の規則

- All containers are covariant in their element types. Adding values widens the result's type; the original container's type and contents stay unchanged.
  各コンテナの要素型は共変です。追加操作は結果の型を拡張し、元のコンテナの型と内容は変更しません。
- `Vec` and `Dict` use PHP arrays with copy-on-write. They are not persistent trees: repeated immutable `append`/`with` calls can cost quadratic total time. Use `fromIterable`/`fromPairs` for bulk construction.
  `Vec`と`Dict`はPHP配列のコピーオンライトを使います。永続木構造ではないため、不変な追加操作を繰り返すと合計時間が二次的に増えます。一括構築には`fromIterable`・`fromPairs`を使います。
- Immutability is shallow. Objects, resources and references inside element values are not recursively copied or frozen.
  不変性は浅いものです。要素内のオブジェクト・資源・参照を再帰的に複製または凍結しません。
  `Vec::fromIterable`と`Dict::fromPairs`は入力配列の第一階層の参照を値から切り離します。
  Other operations that collect values, such as `concat`, `flatMap`, `zip` and `Dict::fromArray`, detach them in the same way. They copy each value because `iterator_to_array`, `array_merge` and array unpacking would carry references along.
  `concat`・`flatMap`・`zip`・`Dict::fromArray`など、値を収集する他の操作も同じように切り離します。`iterator_to_array`・`array_merge`・配列の展開は参照を引き継ぐため、値を一つずつ複製します。
- An iterable passed to this package, or returned to it by a callback, is read for its values only. No operation asks an iterator for a key: `Iterator::key()` is never called. The keys of such an iterable may therefore repeat, be values that no array could hold, or be unavailable altogether. This covers the constructors, `concat`, `zip`, every `flatMap` and every `Stream` stage and terminal operation. A `Dict` takes its keys from inside the pairs; only `Dict::fromArray` uses the keys of its argument, which is an array.
  このパッケージへ渡したiterableと、コールバックが返したiterableからは、値だけを読みます。どの操作もイテレータへキーを要求せず、`Iterator::key()`を呼びません。そのため、iterableのキーは重複していても、配列に持てない値でも、取得できなくても構いません。構築処理・`concat`・`zip`・各`flatMap`・`Stream`の全ての段と終端操作が対象です。`Dict`のキーは組の中から取ります。引数のキーを使うのは、配列を受け取る`Dict::fromArray`だけです。
- Callbacks accept values, not implicit indexes, unless explicitly documented. Dict mappers and predicates receive `(value, key)`; Dict reducers receive `(accumulator, value, key)`. Any PHP callable is accepted. Callbacks may have side effects or throw; exceptions propagate unchanged.
  明記された例外を除き、コールバックには値だけを渡します。Dictの変換・判定には値・キー、集約には累積値・値・キーの順で渡します。PHPのcallableを受け入れ、副作用を禁止せず、例外はそのまま伝播します。
- Callbacks are called directly from this package's `strict_types=1` code. A scalar type that a callback declares for a parameter is therefore enforced strictly: a value of another type raises `TypeError` instead of being converted. For that reason operations that take callbacks do not delegate to PHP's array functions such as `array_map`, which would call the same callback in coercive mode.
  コールバックは、このパッケージの`strict_types=1`のコードから直接呼び出します。そのため、コールバックが引数に宣言したスカラー型は厳密に検査され、別の型の値は変換されず`TypeError`になります。同じコールバックを型変換を行うモードで呼ぶことになるため、コールバックを受け取る操作は`array_map`などのPHPの配列関数へ処理を委ねません。
- Generic PHPDoc types are part of the public contract. Static analysis checks callback/element types. Native PHP checks native parameter types; heterogeneous container contents are not recursively runtime-validated.
  ジェネリクスのPHPDocも公開契約です。コールバックや要素の型は静的解析で確認します。実行時はPHPのネイティブ引数型の検査を行い、格納内容の型を再帰的に検査しません。
- Since `v0.4.0`: where a wrong shape or type would otherwise be converted or dropped silently, the operation checks it at runtime instead. This covers dictionary pairs and their keys, ordering keys, deduplication keys and summed values. Element types in general remain unchecked.
  `v0.4.0`以降：誤った形や型が黙って変換・欠落する箇所では、操作が実行時に検査します。対象は辞書の組とそのキー、並べ替え用のキー、重複判定用のキー、合計する値です。要素の型全般は従来どおり検査しません。
- Since `v0.4.0`: a callback may take its arguments by reference. Reassigning such an argument changes only the callback's own variable: `Vec`, `Dict` and `Stream` keep, return and yield the values they were given. `v0.3.0` guaranteed this for `Dict` only. Objects reached through an argument are still shared, as shallow immutability implies.
  `v0.4.0`以降：コールバックは引数を参照で受け取れます。その引数へ再代入しても、変わるのはコールバック自身の変数だけです。`Vec`・`Dict`・`Stream`は受け取った値を保持し、返し、出力します。`v0.3.0`でこれを保証していたのは`Dict`だけでした。引数から辿れるオブジェクトは、浅い不変性のとおり共有されたままです。

Sections and rows marked `v0.4.0` describe additions or changed behavior in that release; `v0.3.0` retains the historical behavior noted below.
「v0.4.0」と記した節・行は、そのリリースで追加・変更した内容です。`v0.3.0`の挙動は、以下に記した従来の内容です。

## Option：値の存在と欠損

`Option<T>` is an abstract, readonly sum-type API with internal `Some<T>` and `None` implementations. Use factories; inheritance outside this package is not a supported extension mechanism.
`Option<T>`はreadonlyな抽象APIで、内部実装は`Some<T>`と`None`です。生成にはファクトリを使い、パッケージ外からの継承は拡張手段として保証しません。

| API | Behavior / 動作 |
| --- | --- |
| `some(value)` | Always present, including null / nullを含め常に存在 |
| `none()` | `Option<never>`; no value / 値なし |
| `fromNullable(value)` | Only null becomes None / nullのみ欠損へ変換 |
| `isSome()`, `isNone()` | Presence queries / 存在・欠損の判定 |
| `getOrThrow(exception?)` | Value or lazily constructed exception; default `UnderflowException` / 値または必要時に生成する例外 |
| `getOrElse(fallback)` | Value or lazy fallback / 値または遅延代替処理 |
| `getOrDefault(default)` | Since `v0.4.0`. Value, or the given default only on absence; a callable default is not invoked / `v0.4.0`以降。値、または欠損時だけ既定値。callableの既定値も呼ばない |
| `getOrNull()` | Since `v0.4.0`. Value, or null on absence; a present null also reads as null / `v0.4.0`以降。値、または欠損時のnull。存在するnullもnullとして読む |
| `orElse(alternative)` | Since `v0.4.0`. This option when present, else the lazily evaluated alternative option / `v0.4.0`以降。存在すれば自身、欠損時だけ代わりのOptionを評価 |
| `map(mapper)` | Maps Some, preserves resulting null / 存在する値を変換し結果のnullを保持 |
| `mapNullable(mapper)` | Maps Some, null result becomes None / null結果を欠損へ変換 |
| `flatMap(mapper)` | Mapper returns `Option<U>` / Optionを返す変換 |
| `filter(predicate)` | Keeps matching Some / 条件に合う値を保持 |
| `fold(ifNone, ifSome)` | Exactly one branch executes / 対応する一方の分岐を実行 |
| `jsonSerialize()` | Since `v0.4.0`. The value, or null on absence / `v0.4.0`以降。値、または欠損時のnull |

`fromNullable(null)`と、返値型が`null`だけの`mapNullable`は、PHPStan・Psalmのどちらでも`Option<never>`と推論します。その後の`getOrElse`は代替処理の型を保持し、存在しない値の`mixed`や`null`を戻り型へ混ぜません。nullableな入力ではnullを除いた型を保持し、明示的な`some(null)`は従来どおり`Option<null>`です。
Both analyzers infer `Option<never>` for null-only nullable conversions, so `getOrElse` retains the fallback's result type. Nullable unions exclude null from the present type; explicit `some(null)` remains `Option<null>`.

Each operation performs constant container work plus at most one callback.
コンテナ自体の処理は定数時間で、コールバックは高々一回実行します。

`getOrDefault` returns T|D for a default of type D and `getOrNull` returns T|null. `orElse` accepts `callable(): Option<U>` and returns `Option<T|U>`; a present option, including `Some(null)`, is returned as the same instance without invoking the callback. `getOrNull` and JSON encoding cannot tell `Some(null)` from `None`; use `fold` or `isSome` where that difference matters.
`getOrDefault`は既定値の型Dに対してT|D、`getOrNull`はT|nullを返します。`orElse`は`callable(): Option<U>`を受け取り`Option<T|U>`を返します。`Some(null)`を含め存在する場合は、コールバックを呼ばず同じインスタンスを返します。`getOrNull`とJSON出力は`Some(null)`と`None`を区別できません。区別が必要な箇所では`fold`または`isSome`を使います。

## Vec：順序付きリスト

`Vec<T>`は即時評価するゼロ始まりのリストです。変換では元の構造を変更せず、検索結果は欠損を区別する`Option<T>`で受け取れます。`find`・`any`・`every`は出現順に判定し、結果が決まった時点で終了します。全件を評価したい場合は`filter`を使います。

| API | Behavior / 動作 | Time / 時間 |
| --- | --- | --- |
| `empty()`, `of(...items)` | 空リスト・引数順のリストを構築しキーを捨てる / Eager list creation; keys discarded | O(1), O(n) |
| `fromIterable(items)` | 既存Vecは同一インスタンスを再利用。他は一回の即時走査 / Reuse a Vec; collect any other iterable once | VecはO(1)、他はO(n) |
| `toList()` | Copy-on-write PHP list / コピーオンライトのPHPリスト | O(1) until mutation / 変更までO(1) |
| `count()`, `isEmpty()`, `at(index)`, `first()`, `last()` | nullを保持し空・範囲外・負の添字は欠損 / Index queries preserve null; absent positions are None | O(1) |
| `count(predicate)` | `v0.4.0`以降。全件を一回判定して一致件数を返す / Since `v0.4.0`. Count matches after testing every value once | O(n) + callbacks |
| `contains(value)` | `v0.4.0`以降。`===`で比較し型を変換しない / Since `v0.4.0`. Strict identity, no type conversion | 最悪O(n) |
| `find(predicate)` | 最初の一致をOptionで返す。一致なし・空はNone、nullの一致はSome(null) / First matching Option | 最悪O(n)＋述語、最初の一致で終了 |
| `any(predicate)` | 最初の一致でtrue。空は述語を呼ばずfalse / First match wins; false on empty | 最悪O(n)＋述語、最初の一致で終了 |
| `every(predicate)` | 最初の不一致でfalse。空は述語を呼ばずtrue / First rejection stops; true on empty | 最悪O(n)＋述語、最初の不一致で終了 |
| `getIterator()` | Zero-based ordered values / ゼロ始まりの順序付き値 | O(n) traversal / 全走査 |
| `map`, `filter`, `filterMap` | Eager transformations; filterMap unwraps only Some / 即時変換・存在する結果のみ抽出 | O(n) + callbacks |
| `flatMap` | One-level flatten; inner keys discarded / 一段平坦化して内側キーを捨てる | O(n + m) |
| `fold(initial, reducer)` | Left fold; initial returned unchanged on empty / 左畳み込み・空なら初期値 | O(n) + callbacks |
| `reduce(reducer)` | `v0.4.0`以降。初期値なしの左畳み込み。空はNone、一件は集約処理を呼ばない / Since `v0.4.0`. Left fold from the first value; None on empty, no call for one value | O(n) + callbacks |
| `sum()` | `v0.4.0`以降。int・floatだけを加算し空なら整数0 / Since `v0.4.0`. Strict int/float addition; empty is int 0 | O(n) |
| `mkString(formatter, separator, prefix, suffix)` | `v0.4.0`以降。明示的に文字列化し、空なら接頭辞と接尾辞だけ / Since `v0.4.0`. Explicit `(value): string` formatting; empty is prefix + suffix | O(n + L) + callbacks |
| `append(value)`, `concat(items)` | New list, widening element type / 要素型を拡張した新規リスト | O(n), O(n + m) |
| `take(count)`, `drop(count)` | Non-negative count required / 非負個数が必要 | O(result size) |
| `takeWhile(predicate)`, `dropWhile(predicate)` | `v0.4.0`以降。先頭の合致範囲を残す・読み飛ばす。最初の不一致より後は判定しない / Since `v0.4.0`. Keep or skip the leading accepted run; nothing after the first rejection is tested | O(n) + callbacks |
| `reversed()` | `v0.4.0`以降。逆順のコピー / Since `v0.4.0`. Copy in opposite order | O(n) |
| `zip(other)` | `v0.4.0`以降。位置ごとの組。短い方で終了し相手をそれ以上読まない / Since `v0.4.0`. Positional pairs up to the shorter length, without reading the other iterable further | O(min(n, m)) |
| `chunk(size)` | Positive size; trailing remainder retained / 正のサイズ・末尾の余りを保持 | O(n) |
| `partition(predicate)` | `[accepted, rejected]`; one predicate call per value / 合致・非合致の順で返し各値を一回判定 | O(n) + callbacks |
| `uniqueBy(keyOf)` | Strict int/string keys; keep first occurrence / 型を区別し最初の出現を保持 | Expected O(n) / 期待O(n) |
| `unique()` | `v0.4.0`以降。整数・文字列の値そのものをキーにした`uniqueBy`。他の型は`TypeError` / Since `v0.4.0`. `uniqueBy` keyed by the int/string value itself; other types throw `TypeError` | Expected O(n) / 期待O(n) |
| `groupBy(keyOf)` | `v0.4.0`以降。`Dict<G, Vec<T>>`。グループは初出順、各グループ内は元の順序 / Since `v0.4.0`. `Dict<G, Vec<T>>`; first-seen group order, original member order | Expected O(n) + callbacks / 期待O(n) |
| `keyBy(keyOf)` | `Dict<K,T>`; duplicate keys throw / 重複キーは例外 | Expected O(n) / 期待O(n) |
| `sorted(compare)` | Stable sorted copy / 安定ソートしたコピー | O(n log n) + comparisons |
| `sortedBy(keyOf)` | `v0.4.0`以降。キーを各値につき一回計算する安定ソート / Since `v0.4.0`. Stable sort by keys computed once per value | O(n log n) + n callbacks |
| `minBy(keyOf)`, `maxBy(keyOf)` | `v0.4.0`以降。最小・最大のキーを持つ最初の値。空はNone / Since `v0.4.0`. First value with the smallest or largest key; None on empty | O(n) + n callbacks |
| `jsonSerialize()` | `v0.4.0`以降。PHPリストを返しJSON配列になる / Since `v0.4.0`. The PHP list, encoded as a JSON array | O(1) until mutation / 変更までO(1) |
| `stream()` | Lazy view over this snapshot / このスナップショットの遅延走査 | O(1) creation / 生成 |

検索・判定の述語型は`callable(T): bool`です。各要素を高々一回評価し、判定後の中間コレクションを作りません。述語が投げた例外は同じ例外のまま伝播します。副作用がある述語では、全件評価する`filter`と短絡する`find`の評価回数が異なる点に注意してください。

`Vec::fromIterable($existingVec)`は`===`でも同じVecを返します。オブジェクトの複製や要素の凍結を要求する操作ではありません。他のiterableを一度だけ収集する挙動と、配列の第一階層の参照切離しは変わりません。

Ordering keys added in `v0.4.0`: `sortedBy`, `minBy` and `maxBy` accept `callable(T): (int|float|string)` and call it exactly once per value, in order. Number keys compare numerically, as PHP compares int and float. String keys compare bytewise, like `strcmp`, without numeric interpretation: `'10'` precedes `'9'`, and `'1e3'` differs from `'1000'`. The keys of one call must be all numbers or all strings; a mix, or a key of any other type, throws `TypeError`. A `NAN` key throws `InvalidArgumentException`, because it has no position in an order. PHP compares an integer with a float as floats, so integers beyond ±2^53 can compare equal to the same float while differing from each other; when such integers are mixed with float keys the resulting order is unspecified, and `sortedBy` may disagree with `minBy` and `maxBy`. Use keys of one numeric type for magnitudes that large. `sortedBy` keeps values with equal keys in their original order and uses O(n) temporary keys. `minBy` and `maxBy` scan once with O(1) extra state and return the first of several equal extremes. Use `sorted(compare)` for any other ordering, such as dates or locale-aware text.
`v0.4.0`の並べ替え用キー：`sortedBy`・`minBy`・`maxBy`は`callable(T): (int|float|string)`を受け取り、各値につきちょうど一回、順番に呼びます。数値キーはPHPのint・floatの比較どおり数値として比較します。文字列キーは数値として解釈せず、`strcmp`と同じバイト列で比較します。そのため`'10'`は`'9'`より前になり、`'1e3'`と`'1000'`は別のキーです。一回の呼出しのキーは、全て数値か全て文字列でなければなりません。混在やそれ以外の型は`TypeError`です。`NAN`は順序の中に位置を持たないため`InvalidArgumentException`です。PHPは整数と浮動小数点数を浮動小数点数として比較するため、±2^53を超える整数は、互いに異なっていても同じ浮動小数点数と等しいと判定されることがあります。そのような整数と浮動小数点数のキーが混在する場合、結果の順序は規定しません。`sortedBy`と`minBy`・`maxBy`の結果が食い違う場合もあります。その大きさの値には、一種類の数値型のキーを使ってください。`sortedBy`はキーの等しい値を元の順序のまま保ち、O(n)の一時的なキーを使います。`minBy`・`maxBy`は追加状態O(1)の一回の走査で、同じ極値が複数あれば最初の値を返します。日付やロケールを考慮した文字列など、それ以外の順序には`sorted(compare)`を使います。

Aggregation added in `v0.4.0`: `reduce` accepts `callable(T|U, T): U` and returns `Option<T|U>`; the accumulator starts as the first value, so a single value is returned without a call and an empty list yields None rather than null. `sum` follows the same rules as `Dict::sum`: only int and float, integer zero on empty, `TypeError` for anything else, result type `int|float`. `contains` uses `===`, so integer `1` does not match string `'1'` or float `1.0`, and objects match only the same instance. `zip` accepts any iterable, discards its keys, reads exactly min(n, m) of its values, and does not open it at all when this list is empty.
`v0.4.0`の集計：`reduce`は`callable(T|U, T): U`を受け取り`Option<T|U>`を返します。累積値は先頭の値から始まるため、値が一つなら呼出しなしでその値を返し、空リストはnullではなくNoneになります。`sum`は`Dict::sum`と同じ規則です。int・floatだけを加算し、空なら整数0、それ以外は`TypeError`、戻り型は`int|float`です。`contains`は`===`で比較するため、整数`1`は文字列`'1'`や浮動小数点数`1.0`と一致せず、オブジェクトは同じインスタンスだけが一致します。`zip`は任意のiterableを受け取ってそのキーを捨て、ちょうどmin(n, m)個の値を読みます。このリストが空なら相手を開きません。

Reading of other lists since `v0.4.0`: `flatMap`, `concat` and `zip` read another `Vec` from its list directly; the result is the same as for any iterable of the same values. `flatMap` throws `TypeError` when the mapper returns a value that is not iterable. `v0.3.0` raised a PHP warning and skipped a result such as null or a number, and read the public properties of any other object as its values. Iterating a `Vec` with `foreach` hands each value over through an iterator; for loops over many values iterate the array from `toList()`, which is returned without copying.
`v0.4.0`の他のリストの読取り：`flatMap`・`concat`・`zip`は、別の`Vec`をそのリストから直接読みます。結果は、同じ値を持つ他のiterableの場合と同じです。変換処理がiterableでない値を返した場合、`flatMap`は`TypeError`を送出します。`v0.3.0`では、nullや数値などの結果はPHPの警告だけで読み飛ばし、それ以外のオブジェクトは公開プロパティを値として読んでいました。`Vec`を`foreach`で走査すると、値を一つずつイテレータ経由で受け取ります。件数の多いループでは、複製なしで返る`toList()`の配列を走査してください。

Negative take/drop counts and non-positive chunk sizes throw `InvalidArgumentException` immediately. `uniqueBy` accepts only int/string keys, including negative integers, numeric strings, empty strings and strings containing null bytes. It does not define object equality or float hashing.
take/dropの負数、chunkの0以下は即座に`InvalidArgumentException`になります。重複判定のキーは整数・文字列のみで、負の整数・数値文字列・空文字・nullバイトを含む文字列も扱います。オブジェクトの等価性や浮動小数点数のハッシュは定義しません。

## Dict：キーの型を区別する辞書

`filter`・`find`・`any`・`every`・`fold`・`merge`は`v0.2.0`で追加しました。
`filter`, `find`, `any`, `every`, `fold` and `merge` were added in `v0.2.0`.

`groupBy`・`partition`・`flatMap`・述語付き`count`・`sum`・`mkString`・`toArray`・`getOrDefault`は`v0.3.0`で追加・拡張しました。
`groupBy`, `partition`, `flatMap`, predicate-based `count`, `sum`, `mkString`, `toArray` and `getOrDefault` were added or extended in `v0.3.0`.

| API | Behavior / 動作 | Time / 時間 |
| --- | --- | --- |
| `empty()`, `fromPairs(pairs)` | Empty or insertion-ordered creation / 空または挿入順の構築 | O(1), expected O(n) |
| `fromArray(array)` | Since `v0.4.0`. One pass over a native array, keeping its integer and string keys as PHP stores them / `v0.4.0`以降。ネイティブ配列を一回走査し、PHPが保持する整数・文字列キーをそのまま使う | Expected O(n) / 期待O(n) |
| `has(key)`, `get(key)` | Strict key lookup; present null stays Some / キーの型を区別しnullも存在として保持 | Expected O(1) |
| `count()`, `count(null)`, `isEmpty()` | Size queries; PHP `count($dict)` unchanged / 件数の判定、PHPのcountも従来どおり | O(1) |
| `count(predicate)` | Count matches after testing every entry once / 全件を一回判定して一致件数を返す | O(n) + callbacks |
| `getOrDefault(key, default)` | Missing-only value fallback; null and callable values preserved / 欠損時だけ既定値を返し、null・callableを値として保持 | Expected O(1) |
| `with(key, value)` | Explicit replacement or insertion; preserves old position / 明示的な置換または追加・既存位置を保持 | O(n) copying |
| `without(key)` | Remove key; missing is harmless. Since `v0.4.0`: a missing key returns the same instance / キーを除去・未登録でも正常終了。`v0.4.0`以降：未登録なら同じインスタンスを返す | O(n) copying; since `v0.4.0`: expected O(1) when missing / `v0.4.0`以降：未登録なら期待O(1) |
| `mapValues(mapper)` | Mapper receives `(value, key)` / 値・キーの順で変換 | O(n) + callbacks |
| `groupBy(keyOf)` | `Dict<G, Dict<K, V>>`; strict group keys and original inner keys / グループ・元キーとも型を区別し内側も辞書にする | Expected O(n) + callbacks / 期待O(n) |
| `partition(predicate)` | `[accepted, rejected]` dictionaries; original keys/order / 元キーと順序を保持して合致・非合致の辞書へ分割 | O(n) + callbacks |
| `flatMap(mapper)` | Eager one-level expansion of pairs; duplicate typed keys throw / 組を一段だけ即時展開し型の等しい重複キーを拒否 | Expected O(n + m) + callbacks / 出力m件、期待O(n + m) |
| `sum()` | Strict int/float addition; empty is int 0 / int・floatだけを加算し空なら整数0 | O(n) |
| `mkString(formatter, separator, prefix, suffix)` | Explicit `(value, key): string` formatting; empty is prefix + suffix / 明示的に文字列化し、空なら接頭辞と接尾辞だけ | O(n + L) + callbacks / 出力Lバイト |
| `filter(predicate)` | Keep matching entries and their original key types/order; eager / キーの型・順序を保ち条件に合う登録を即時抽出 | O(n) + callbacks |
| `find(predicate)` | First matching `[key, value]` as `Option<array{K, V}>`; empty/missing is None / 最初に一致する組を返し、空・一致なしは欠損 | Worst O(n) + callbacks; short-circuit / 最悪O(n)、短絡 |
| `any(predicate)` | First match returns true; empty is false / 最初の一致でtrue、空はfalse | Worst O(n) + callbacks; short-circuit / 最悪O(n)、短絡 |
| `every(predicate)` | First rejection returns false; empty is true / 最初の不一致でfalse、空はtrue | Worst O(n) + callbacks; short-circuit / 最悪O(n)、短絡 |
| `fold(initial, reducer)` | Left fold with `(accumulator, value, key)`; empty returns initial unchanged / 累積値・値・キーの順で左畳み込み、空なら初期値をそのまま返す | O(n) + callbacks |
| `merge(other)` | Right-hand values replace matching typed keys at their original positions; new keys append / 同じ型のキーは右側の値で既存位置を置換し、新しいキーは末尾へ追加 | Expected O(n + m) / 期待O(n + m) |
| `keys()`, `values()` | Ordered Vec views / 順序付きVecを返す | O(n) |
| `toPairs()`, `getIterator()` | `[key, value]` pairs; lossless key types / 型を損なわないキーと値の組 | O(n) |
| `toArray()` | Native array only if every key retains its type; coercion throws / 全キーの型を保持できる場合だけPHP配列へ変換 | Expected O(n); since `v0.4.0`: O(1) until mutation unless a key needed escaping / 期待O(n)。`v0.4.0`以降：退避したキーがなければ変更までO(1) |
| `jsonSerialize()` | Since `v0.4.0`. JSON object in insertion order; colliding or NUL-prefixed keys throw / `v0.4.0`以降。挿入順のJSONオブジェクト。衝突するキーとNULで始まるキーは例外 | O(n) |

Representation since `v0.4.0`: a dictionary keeps its values in one native array under their own keys. Only a string key that PHP would turn into an integer key, such as `'1'`, and a string key starting with a NUL byte are stored under an escaped key; a second array maps each escaped key to its original. Unlike `v0.3.0`, which kept a `[key, value]` array per entry, it retains no per-entry array. Integer keys are looked up directly. So are string keys, unless the dictionary also holds an integer or escaped key and the string could be read as a number: it starts with a digit other than a leading zero, a minus sign or a byte below them. In exchange, `toPairs()`, `getIterator()` and `find` build a pair when called: `toPairs()` allocates n pairs on every call instead of sharing stored ones. Dictionaries with equal entries in equal order hold equal internal state, whatever operations produced them.
`v0.4.0`の内部表現：辞書は値を一つのネイティブ配列に、そのキー自身で保持します。`'1'`のようにPHPが整数キーへ変える文字列キーと、NULバイトで始まる文字列キーだけを退避したキーで格納し、退避したキーと元のキーの対応をもう一つの配列に持ちます。項目ごとに`[キー, 値]`の配列を持っていた`v0.3.0`と違い、項目ごとの配列を保持しません。整数キーはそのまま検索します。文字列キーもそのまま検索しますが、辞書が整数キーまたは退避したキーも持ち、かつその文字列が数値として読まれ得る場合は別です。先頭ゼロ以外の数字・負号・それより前に並ぶバイトで始まる文字列が該当します。その代わり、`toPairs()`・`getIterator()`・`find`は呼出し時に組を生成します。`toPairs()`は保持している組を共有せず、呼出しのたびにn個の組を確保します。同じ項目を同じ順序で持つ辞書は、どの操作で作られても内部状態が等しくなります。

Pair checks since `v0.4.0`: `fromPairs` and `flatMap` verify every entry at runtime. An array that is not exactly two elements at offsets 0 and 1 throws `InvalidArgumentException`. An entry that is not an array, a key that is neither an integer nor a string, and a `flatMap` mapper result that is not iterable throw `TypeError`; a float key is not truncated and a bool or null key is not converted. In `v0.3.0` a missing element raised only a PHP warning and stored null, extra elements were ignored, and a mapper result that was not iterable raised only a warning or, for an object, had its public properties read as entries. `fromArray` needs no such checks: it copies each key and value once and detaches first-level references like the other constructors. PHP turns a numeric string key into an integer key when an array is written, so `['1' => 'a']` arrives with the integer key 1. The few arrays in which PHP itself keeps a numeric string key, such as the result of `get_defined_vars()`, keep that key as a string, distinct from the integer.
`v0.4.0`の組の検査：`fromPairs`と`flatMap`は全ての項目を実行時に検査します。位置0と1のちょうど二要素でない配列は`InvalidArgumentException`です。配列でない項目、整数でも文字列でもないキー、iterableでない`flatMap`の変換結果は`TypeError`です。浮動小数点数のキーを切り捨てず、bool・nullのキーも変換しません。`v0.3.0`では、要素の不足はPHPの警告だけでnullを格納し、余分な要素は無視していました。iterableでない変換結果は警告だけで読み飛ばし、オブジェクトの場合は公開プロパティを項目として読んでいました。`fromArray`にこの検査は不要です。各キーと値を一回複製し、他の構築処理と同じく第一階層の参照を切り離します。PHPは配列への書込み時に数値文字列キーを整数キーへ変えるため、`['1' => 'a']`は整数キー1として届きます。`get_defined_vars()`の結果など、PHP自身が数値文字列キーを保持しているまれな配列では、そのキーを整数とは別の文字列キーとして保持します。

Duplicates are rejected during bulk construction, even if the previous value is null. Removing and reinserting a key moves it to the end. Hash complexity assumes ordinary PHP hash-table behavior and bounded key length; hashing long strings also costs their length.
一括構築での重複は先行値がnullでも拒否します。除去後に再挿入したキーは末尾に移動します。ハッシュの計算量は通常のPHPハッシュテーブルと有界なキー長を前提とし、長い文字列のハッシュには文字列長に応じたコストがかかります。

Dict predicates have type `callable(V, K): bool`. They run in insertion order, at most once per visited entry. `filter` visits every entry and retains O(k) output for k matches. `find`/`any`/`every` stop when their result is known, retain O(1) additional container state and do not build an intermediate dictionary. Empty dictionaries do not invoke the predicate. A matching null value produces `Some([key, null])` from `find`, not None; `get(key)` continues to return just the value as `Option<V>`. Callback exceptions propagate unchanged and no partial result is returned.
Dictの述語は`callable(V, K): bool`で、挿入順に訪問した各登録を高々一回評価します。`filter`は全件を評価し、一致したk件分の出力をO(k)で保持します。`find`・`any`・`every`は結果が決まると終了し、中間辞書を作らず、コンテナ自体の追加状態はO(1)です。空なら述語を呼びません。`find`でnullの値が一致した場合はNoneではなく`Some([key, null])`です。キー指定の`get`は引き続き値だけを`Option<V>`で返します。コールバックの例外はそのまま伝播し、部分的な結果は返しません。

`fold` accepts initial type A and reducer `callable(A|B, V, K): B`, returning A|B. It passes the previous result to the next call in insertion order, or returns the exact initial value on an empty dictionary. Its extra memory is the accumulator and callback allocations, not a materialized list of entries. Container immutability does not freeze a mutable accumulator or objects modified by a callback.
`fold`は初期値Aと`callable(A|B, V, K): B`の集約処理を受け取り、A|Bを返します。挿入順に直前の結果を次の呼出しへ渡し、空の辞書では初期値そのものを返します。追加メモリは累積値とコールバックが確保する領域で、登録一覧を別途実体化しません。コンテナの不変性は、可変な累積値やコールバックが操作するオブジェクトを凍結するものではありません。

`merge` explicitly replaces values, like repeated `with`, while combining the dictionaries in one operation. Exact typed-key matches use the right-hand value, including null, without moving the existing left-hand position. Right-hand keys absent on the left append in right-hand insertion order. Integer `1` and string `'1'` remain separate, and neither input dictionary changes. Merging `Dict<K, V>` with `Dict<KOther, VOther>` yields `Dict<K|KOther, V|VOther>`. The result retains at most O(n + m) entries; values are not deep-copied. This avoids the repeated whole-dictionary copies of a loop calling `with`.
`merge`は`with`と同様に明示的に値を置換し、二つの辞書を一回の操作で結合します。型も同じキーにはnullを含む右側の値を使い、左側の既存位置は動かしません。左側にない右側のキーは、右側の挿入順で末尾へ追加します。整数`1`と文字列`'1'`は別のキーとして保持し、どちらの入力も変更しません。`Dict<K, V>`と`Dict<KOther, VOther>`の結合結果は`Dict<K|KOther, V|VOther>`です。出力の保持領域は最大O(n + m)で、値の深いコピーは行いません。`with`をループで繰り返す場合の辞書全体の反復コピーを避けられます。

### 分類・展開・集計・出力の契約 / Grouping, expansion, aggregation and export

`groupBy` accepts `callable(V, K): G`, with G restricted to int|string, and returns `Dict<G, Dict<K, V>>`. Groups follow the order of their first occurrence. Each inner dictionary retains original key types, relative insertion order and null values. Integer group key `1` differs from string `'1'`. `partition` returns `array{Dict<K, V>, Dict<K, V>}` in accepted/rejected order. Both operations visit every source entry once, preserve the original pair even if a callback changes its local arguments by reference, and keep O(n) total entries plus group containers. Empty input yields an empty grouping dictionary or two empty dictionaries without invoking callbacks.
`groupBy`は`callable(V, K): G`を受け取り、Gをint|stringに限定して`Dict<G, Dict<K, V>>`を返します。グループは最初の出現順で、各内側辞書は元のキー型・相対的な挿入順・nullを保持します。グループキーの整数`1`と文字列`'1'`も別です。`partition`は合致・非合致の順に`array{Dict<K, V>, Dict<K, V>}`を返します。両方とも元の各項目を一回だけ訪問し、コールバックがローカル引数を参照渡しで変更しても元の組を保持します。合計O(n)件とグループのコンテナを保持し、空ならコールバックを呼ばず空の分類辞書または二つの空辞書を返します。

`flatMap` accepts `callable(V, K): iterable<mixed, array{KNew, VNew}>`, with KNew restricted to int|string, and returns `Dict<KNew, VNew>`. It visits source entries in insertion order and completely consumes each returned iterable before invoking the next mapper. Inner iterable indexes are discarded; the keys inside its pairs are retained. A Dict is itself a suitable iterable of pairs. Empty iterables omit an entry; an empty source does not invoke the mapper. Repeated strictly typed output keys throw `InvalidArgumentException`, even when an earlier value is null, matching `fromPairs` rather than the replacement behavior of `merge`. Output retains O(m) entries, excluding input/callback allocations. An exception returns no partial result and propagates unchanged; callback side effects are not rolled back. Infinite inner iterables cannot complete.
`flatMap`は`callable(V, K): iterable<mixed, array{KNew, VNew}>`を受け取り、KNewをint|stringに限定して`Dict<KNew, VNew>`を返します。元辞書を挿入順で訪問し、返されたiterableを最後まで走査してから次の変換処理を呼びます。内側iterableの添字は捨て、組の中のキーを保持します。Dict自身も組のiterableとして返せます。空のiterableなら出力を省き、元辞書が空なら変換処理を呼びません。型まで一致する出力キーの重複は、先行値がnullでも`InvalidArgumentException`です。上書きする`merge`ではなく`fromPairs`と同じ方針です。出力は入力やコールバックの確保領域を除きO(m)件を保持します。例外はそのまま伝播して部分結果を返さず、コールバックの副作用は巻き戻しません。無限の内側iterableは完了できません。

`count(predicate)` calls `callable(V, K): bool` once per entry, in insertion order, without an intermediate dictionary. It uses O(1) additional container state; empty dictionaries return 0 without invoking the predicate. Omitting the predicate, passing null, or using PHP's `count($dict)` retains the constant-time size query.
`count(predicate)`は中間辞書を作らず、`callable(V, K): bool`を挿入順で一件につき一回呼びます。追加のコンテナ状態はO(1)、空なら述語を呼ばず0を返します。述語の省略・null指定・PHPの`count($dict)`は、定数時間の全件数取得を維持します。

`sum()` adds int/float values from integer 0 in insertion order, with O(1) extra container state. Numeric strings, bool, null, arrays and objects throw `TypeError` when encountered; it does not follow PHP's permissive numeric coercions. Values are checked at runtime: calling `sum()` on an arbitrary Dict is not statically rejected based on its V parameter. The result is `int|float`, including for integer-only input because [integer overflow produces a float](https://www.php.net/manual/en/language.types.integer.php). Empty dictionaries return int 0. Native floating-point rounding, `NAN` and infinities remain possible; this is not a decimal/money arithmetic API.
`sum()`は整数0からint/floatの値を挿入順に加算し、追加のコンテナ状態はO(1)です。数値文字列・bool・null・配列・オブジェクトは見つかった時点で`TypeError`になり、PHPの緩い数値変換には従いません。値の数値型は実行時に確認し、任意のDictへの`sum()`呼出し自体をVの型に基づいて静的に拒否するものではありません。[整数の桁あふれはfloatになる](https://www.php.net/manual/en/language.types.integer.php)ため、整数だけでも戻り型は`int|float`です。空なら整数0を返します。浮動小数点の丸め・`NAN`・無限大はPHPの演算どおりに生じ得るため、十進数・金額専用の演算APIではありません。

`mkString` requires `callable(V, K): string`, called once per entry in insertion order; callback return types follow the general static generic contract above. Separator, prefix and suffix default to the empty string. Separators occur only between formatted entries. Empty input does not invoke the formatter and returns prefix + suffix. Formatting is explicit: null, objects, arrays and keys are not implicitly assigned a display meaning. The retained output is O(L) bytes for L output bytes; intermediate formatter/container allocations can add O(n + L). The formatter and its exceptions are evaluated immediately.
`mkString`は`callable(V, K): string`を必須とし、挿入順で一件につき一回呼びます。コールバックの戻り型は前述の静的なgeneric契約に従います。separator・prefix・suffixの既定値は空文字で、separatorは項目間だけに入ります。空なら文字列化を呼ばずprefixとsuffixだけを返します。null・オブジェクト・配列・キーの表示上の意味を暗黙に決めず、文字列化を明示します。出力LバイトをO(L)で保持し、コールバックや中間コンテナの確保分としてO(n + L)が加わり得ます。文字列化とその例外は呼出し時に即時評価されます。

`toArray()` returns `array<K, V>` in insertion order, with O(n) output storage, only if PHP preserves every original key's type. [Native PHP arrays coerce some numeric string keys to integers](https://www.php.net/manual/en/language.types.array.php). Such keys throw `InvalidArgumentException` even in isolation: `'1'` is rejected, while `'01'`, `'+1'`, nonnumeric strings and integers can be preserved. This rejects type loss before an integer/string collision can silently discard a value. It performs no recursive value conversion and preserves null values. Use `toPairs()` for a lossless representation of every valid Dict key.
`toArray()`はPHPが元キーの型をすべて保持できる場合だけ、挿入順の`array<K, V>`を返し、O(n)の出力領域を使います。[PHP配列は一部の数値文字列キーを整数へ変換します](https://www.php.net/manual/en/language.types.array.php)。そのため`'1'`は単独でも`InvalidArgumentException`で拒否し、`'01'`・`'+1'`・非数値文字列・整数など型を保持できるキーは変換できます。型の損失そのものを拒否するため、整数/文字列の衝突で値を失うこともありません。値を再帰変換せずnullも保持します。全ての有効なDictキーを損失なく表すには`toPairs()`を使います。

`getOrDefault(key, default)` returns V|D for a default of type D. It looks up the exact typed key and returns a present value unchanged, including null. Only absence returns the supplied default, with no invocation when that default is callable. The default expression is evaluated by PHP before the method call, just like any argument; use `get(key)->getOrElse(fallback)` for lazy creation. The lookup uses O(1) extra container state and does not allocate an Option.
`getOrDefault(key, default)`は既定値Dに対してV|Dを返します。キーを型も含めて照合し、存在すればnullを含め元の値をそのまま返します。欠損時だけ指定した既定値を返し、callableでも実行しません。既定値の式自体は他の引数と同じく呼出し前にPHPが評価するため、遅延生成には`get(key)->getOrElse(fallback)`を使います。検索時の追加状態はO(1)でOptionを生成しません。

### JSONへの出力 / JSON encoding

Since `v0.4.0`. `Vec`, `Dict` and `Option` implement `JsonSerializable`; in `v0.3.0` `json_encode` produced `{}` for all three. A `Vec` encodes as a JSON array, including `[]` when empty. A `Dict` encodes as a JSON object in insertion order, including `{}` when empty and an object rather than an array when its keys are 0, 1, 2. An `Option` encodes a present value as itself and absence as null. Nested containers follow the same rules.
`v0.4.0`以降。`Vec`・`Dict`・`Option`は`JsonSerializable`を実装します。`v0.3.0`では三つとも`json_encode`の結果が`{}`でした。`Vec`は空の場合の`[]`も含めJSON配列になります。`Dict`は挿入順のJSONオブジェクトになり、空なら`{}`、キーが0・1・2でも配列ではなくオブジェクトです。`Option`は存在する値をその値として、欠損をnullとして出力します。入れ子のコンテナも同じ規則に従います。

JSON object keys are strings, so `Dict::jsonSerialize()` throws `InvalidArgumentException` when an integer key and a string key have the same digits, and when a string key starts with a NUL byte, which PHP cannot emit as an object member. No entry is dropped silently and the dictionary is unchanged. An integer key on its own becomes the string of its digits, as JSON requires. `Some(null)` and `None` both encode as null. `Stream` does not implement `JsonSerializable`; materialize it with `toVec()` first.
JSONオブジェクトのキーは文字列です。そのため`Dict::jsonSerialize()`は、同じ数字の整数キーと文字列キーがある場合と、PHPがオブジェクトのメンバーとして出力できないNULバイトで始まる文字列キーがある場合に`InvalidArgumentException`を送出します。項目を黙って捨てることはなく、辞書も変更しません。整数キー単独の場合は、JSONの仕様どおりその数字の文字列になります。`Some(null)`と`None`はどちらもnullになります。`Stream`は`JsonSerializable`を実装しません。`toVec()`で実体化してから出力します。

## Stream：必要な分だけ遅延評価

| API | Behavior / 動作 |
| --- | --- |
| `fromFactory(factory)` | Stores callable without opening source / 入力を開かず生成処理を保持 |
| `getIterator()` | Fresh source per traversal; source keys discarded / 走査ごとに新規入力・キーは捨てる |
| `map`, `filter`, `filterMap`, `flatMap` | Lazy equivalents of Vec operations / Vecの対応操作の遅延版 |
| `take(count)` | No read beyond requested output; zero does not open source / 上限より先を読まずゼロなら入力を開かない |
| `drop(count)` | Skips input values lazily / 値を遅延して読み飛ばす |
| `takeWhile(predicate)` | Since `v0.4.0`. Yields while accepted; reads one rejected value and nothing after it / `v0.4.0`以降。合致する間だけ返し、不一致の値を一つ読んでそれ以降を読まない |
| `dropWhile(predicate)` | Since `v0.4.0`. Skips the leading accepted values, then yields the rest untested / `v0.4.0`以降。先頭の合致する値を読み飛ばし、残りは判定せず返す |
| `chunk(size)` | Since `v0.4.0`. Lazy `Stream<Vec<T>>`; each chunk is yielded as soon as it is full, the remainder last / `v0.4.0`以降。遅延する`Stream<Vec<T>>`。満たされた時点で返し、余りは最後に返す |
| `first()`, `isEmpty()` | At most one output value; no materialization / 高々一出力を確認・実体化しない |
| `find(predicate)` | Since `v0.4.0`. First accepted output as an Option, including null; reads nothing after it / `v0.4.0`以降。nullを含め最初に合致した出力をOptionで返し、それ以降を読まない |
| `any(predicate)`, `every(predicate)` | Short-circuit; empty yields false/true respectively / 短絡評価・空ならfalse/true |
| `fold(initial, reducer)` | Consumes finite output / 有限の出力を走査し切る |
| `toVec()` | Explicit materialization and reusable snapshot / 明示的に実体化して再利用可能にする |

Since `v0.4.0`: `chunk` throws `InvalidArgumentException` for a non-positive size immediately, before the source is opened, and reads exactly `size` values per full chunk without reading ahead. `takeWhile` must read the first rejected value to learn that it is rejected; that value is tested once and never yielded. Each traversal of a `dropWhile` stream starts testing from the beginning again. Stages read their upstream factory directly, so a traversal runs one generator per stage where `v0.3.0` ran two; evaluation order, laziness and resource release are unchanged. `toVec()` returns the same `Vec` instance when the factory itself returns a `Vec`. `flatMap` reads each mapped iterable for its values only, as every stage does, and `getIterator()` numbers the output anew. It checks a mapper result when the traversal reaches it: a result that is not iterable throws `TypeError`. `v0.3.0` raised a PHP warning and skipped a result such as null or a number, and read the public properties of any other object as its values.
`v0.4.0`以降：`chunk`は正でないサイズに対し、入力を開く前に即座に`InvalidArgumentException`を送出します。満たされたチャンクごとにちょうど`size`個の値を読み、先読みしません。`takeWhile`は不一致であることを知るために最初の不一致の値を読む必要があります。その値は一回だけ判定し、出力しません。`dropWhile`のストリームは、走査のたびに最初から判定し直します。各段は上流の生成処理を直接読むため、一回の走査で動くジェネレータは段ごとに一つです（`v0.3.0`では二つ）。評価順・遅延性・資源の解放は変わりません。生成処理が`Vec`そのものを返す場合、`toVec()`は同じ`Vec`インスタンスを返します。`flatMap`も他の段と同じく、変換結果の各iterableから値だけを読み、出力の番号は`getIterator()`が振り直します。変換結果は走査がそこへ達した時点で検査し、iterableでない値には`TypeError`を送出します。`v0.3.0`では、nullや数値などの結果はPHPの警告だけで読み飛ばし、それ以外のオブジェクトは公開プロパティを値として読んでいました。

Pipeline construction is O(1) per stage. Streaming stages retain O(1) container state per stage, excluding the source, callbacks and values they allocate. Total retained state is proportional to pipeline depth. `toVec` retains O(n) output. Traversal cost includes all upstream work needed to produce the requested output. Side effects, source exceptions and callback exceptions propagate during traversal. Factories must return fresh iterables; no single-use generator adapter is exposed in this API.
構築は段ごとにO(1)です。各段が保持するコンテナ状態はO(1)ですが、入力・コールバックやそれらの確保領域は含みません。全体の保持状態は段数に比例します。`toVec`はO(n)の出力を保持します。走査の時間には要求出力を作るために必要な上流の処理も含まれます。副作用・入力例外・コールバック例外は走査中に生じます。生成処理は毎回新しいiterableを返す契約で、一回限りのジェネレータ用アダプタは公開していません。
