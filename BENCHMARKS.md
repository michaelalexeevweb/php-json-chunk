# Benchmarks

Seven libraries and plain `json_decode()`, over the same documents, from ten thousand records to five
million — and this library twice: handing back arrays, and handing back objects with `mapTo()`. One
machine, 2026-12-04, PHP 8.4, opcache off, version 3.0.0, median of 2 runs (`json_decode()`: of 3,
each in a process of its own; the block sizes: of 5), load around five to seven — another project's
tests ran beside it. Yours will differ — what carries over is the **shape** of each line, not the
milliseconds.

Every section below is from this session, except building an NDJSON index with workers, which has no
script and says so. What changed in the library is listed in the [changelog](CHANGELOG.md).

Reproducible from the repository:

```bash
php bin/benchmark.php --runs=2 --sizes=10000,50000,100000,500000,1000000,5000000
# json_decode() of the whole file, one process per read, and under a 512 MB limit
php bin/benchmark-json-decode.php --runs=3
# every BlockSize of this library, five runs each
php bin/benchmark.php --runs=5 --sizes=10000,50000,100000,500000,1000000,5000000 --block-sizes --parsers=PhpJsonChunk
```

Back to the [README](README.md).

## The question worth asking first

**Does the file fit in memory?** If it does, `json_decode()` is the simplest thing to use, and the
faster: this library takes 1.3 to 1.4 times as long at every size measured here, from ten thousand
records to five million. Streaming is paid for in time — up to half as long again — and in nothing
else.

`json_decode()` on the whole file, same documents:

| Records | File | Time | Peak memory | Under a 512 MB limit |
|---:|---:|---:|---:|:--|
| 10k | 0.8 MB | 3.4 ms | 7.1 MB | fine |
| 50k | 3.9 MB | 17.4 ms | 35.1 MB | fine |
| 100k | 7.9 MB | 34.5 ms | 70.2 MB | fine |
| 500k | 39.9 MB | 178 ms | 349.3 MB | fine |
| 1M | 80.0 MB | 359 ms | 698.8 MB | **out of memory** |
| 5M | 404.3 MB | 1 798 ms | **3 545.9 MB** | **out of memory** |

It needs about **9× the size of the file**, every time — between 8.7× and 9.0× at every size
measured — and that ratio does not improve. Give PHP 4 GB and it reads the 404 MB document in under two
seconds. Give it the 512 MB that many deployments run with, and it stops at a file of roughly
58 MB.

`PhpJsonChunk` reads that same 404 MB document at **0.16 MB**, in 2.44 s.

## Memory: flat against climbing

```mermaid
xychart-beta
    title "Peak memory (MB): json_decode against streaming"
    x-axis "records" [10k, 50k, 100k, 500k, 1M, 5M]
    y-axis "peak MB" 0 --> 3600
    line "json_decode()" [7.1, 35.1, 70.2, 349.3, 698.8, 3545.9]
    line "PhpJsonChunk" [0.16, 0.16, 0.16, 0.16, 0.16, 0.16]
```

The flat line along the bottom is the whole product. It is 0.16 MB at ten thousand records and
0.16 MB at five million, because memory follows the biggest single element — and the 4 KB run of
elements decoded at once — never the length of the file. Every streaming reader in this comparison has
a flat line here; they differ only in how low it sits — from 0.01 MB to 0.31 MB — and all of them are
invisible against `json_decode()`. Objects do not change that: with `mapTo()` this library stays at
0.16 MB, each object living as long as its item does.

## Time: every line is straight, the slope is what differs

```mermaid
xychart-beta
    title "Time (seconds) by record count"
    x-axis "records" [10k, 50k, 100k, 500k, 1M, 5M]
    y-axis "seconds" 0 --> 400
    line "json_decode()" [0.003, 0.02, 0.03, 0.18, 0.36, 1.80]
    line "PhpJsonChunk" [0.005, 0.02, 0.05, 0.24, 0.51, 2.44]
    line "PhpJsonChunk mapTo()" [0.01, 0.05, 0.10, 0.49, 0.97, 4.93]
    line "Symfony json-streamer" [0.05, 0.25, 0.50, 2.29, 4.66, 24.95]
    line "JsonMachine" [0.10, 0.49, 0.97, 4.91, 10.34, 51.68]
    line "crocodile2u" [0.11, 0.56, 1.14, 5.69, 12.04, 62.23]
    line "Salsify" [0.30, 1.56, 3.06, 15.38, 31.54, 163.50]
    line "JsonCollectionParser" [0.31, 1.55, 3.12, 15.86, 32.71, 164.46]
    line "JsonDecodeStream" [0.74, 3.67, 7.41, 37.22, 83.28, 390.28]
```

Nothing here degrades as the file grows — every line is straight, so a document ten times bigger takes
ten times longer and no worse. What separates them is the constant, and the spread is wide: at five
million records the range is 2.4 s to 390 s. `PhpJsonChunk` and `json_decode()` lie on top of each other
along the bottom, `mapTo()` just above them.

`PhpJsonChunk` reads **about half a millisecond per thousand records** at every size measured:

| Records | 10k | 50k | 100k | 500k | 1M | 5M |
|---|---:|---:|---:|---:|---:|---:|
| ms per 1 000 records | 0.49 | 0.47 | 0.50 | 0.47 | 0.51 | 0.49 |

## The numbers

**Every number is one complete read**: open the file, walk every record to the end, hand each one back
as a PHP value. Not a chunk, not a sample, and no `chunkSize` — the loop is item by item. So the
5 000 000 row is five million records read, and 2 441 ms over five million records is **0.49 µs
per record**.

Time in milliseconds, with the wall-clock reading beneath it once milliseconds stop being legible.
`json_decode()` is in the table because it is what everyone actually compares against — it is not a
streaming reader, and its column is there to be beaten on memory.

| Records | `json_decode()` | PhpJsonChunk | PhpJsonChunk `mapTo()`² | Symfony json-streamer² | JsonMachine | crocodile2u | Salsify¹ | JsonCollectionParser | JsonDecodeStream |
|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| 10k | *3.4* | **4.9** | 10.4 | 46.4 | 98.5 | 112.6 | 295.1 | 313.0 | 740.4 |
| 50k | *17.4* | **23.7** | 48.6 | 247.7 | 491.6 | 558.4 | 1 558.1 | 1 553.2 | 3 670.8 |
| 100k | *34.5* | **49.7** | 98.9 | 504.4 | 973.3 | 1 135.5 | 3 055.7 | 3 115.5 | 7 409.2 |
| 500k | *178.4* | **236.2** | 485.5 | 2 287.1 | 4 910.2 | 5 687.9 | 15 384.7<br><sub>15 s</sub> | 15 863.0<br><sub>16 s</sub> | 37 220.7<br><sub>37 s</sub> |
| 1M | *359.0* | **506.1** | 972.8 | 4 664.1 | 10 343.5<br><sub>10 s</sub> | 12 040.7<br><sub>12 s</sub> | 31 542.7<br><sub>32 s</sub> | 32 707.7<br><sub>33 s</sub> | 83 276.5<br><sub>1m 23s</sub> |
| 5M | *1 798.4*<br><sub>1.8 s</sub> | **2 441.3**<br><sub>**2.4 s**</sub> | 4 928.4<br><sub>4.9 s</sub> | 24 952.8<br><sub>25 s</sub> | 51 678.1<br><sub>52 s</sub> | 62 232.7<br><sub>1m 2s</sub> | 163 504.1<br><sub>2m 44s</sub> | 164 459.3<br><sub>2m 44s</sub> | 390 283.8<br><sub>6m 30s</sub> |
| **peak MB** | **7.1 → 3 546** | 0.16 | 0.16 | 0.19–0.26 | 0.31 | **0.01** | 0.03–0.04 | 0.03–0.04 | 0.04 |

Five million records is where the spread stops being an abstraction: two and a half seconds against
six and a half minutes, over the same 404 MB file.

**Read the last row across, not down.** Every streaming reader holds the same memory at ten thousand
records as at five million — a few of them wander by a hundredth of a megabyte between sizes, which is
rounding, not growth. `json_decode()` has an arrow instead of a number, because its memory *is* the
file: close to 9× of it, every time. That is the only difference in this table that changes what is
possible, rather than what is quick.

`json_decode()` is faster than this library at every size — 1.3 to 1.4 times in this run. It stops
running at a file of roughly 58 MB under a 512 MB limit, and that is the whole reason the rest of this
table exists.

Among the streaming readers, `PhpJsonChunk` is the fastest at every size — **20 to 21 times** quicker
than JsonMachine, the next one along that hands back arrays: 20× at ten thousand records and at a
hundred thousand, 21× at five million.

**Objects, like for like.** Symfony's json-streamer hands back an object of a class for each item, not
an array, so it is compared with this library's `mapTo()` building the same class: `mapTo()` is **4.5 to
5.1 times** as fast at every size, and builds its objects in about twice the time it takes to read the
arrays — 1.9 to 2.1 times.

It is **not** the thinnest: `crocodile2u` holds a sixteenth of the memory and three others hold about a
quarter of it. What 0.16 MB buys is a decoded PHP value per item and a key path to reach it; a parser
that hands you events rather than values has less to keep.

<sub>¹ `salsify` is a SAX parser and is not doing the same work: the listener in the benchmark counts
elements without ever building one, so its time is a floor rather than a like-for-like measurement.
Every other column hands back a PHP value for each element, and the benchmark iterates all of them.</sub>

<sub>² These two hand back an object per record — the same `BenchmarkRecord` class of four typed
properties — rather than an array: Symfony by setting its properties, `mapTo()` through its
constructor. Symfony is read as an iterable, so that it streams; read as a list it gathers every object
before handing back the first.</sub>

## Every reader and every block size

The same documents again, with this library at each of its [block sizes](docs/reading.md#block-size-memory-against-speed)
— time in milliseconds. Its rows come from their own run, five rounds each; the default read 100 000
records in 47.5 ms there and in 49.7 ms in the run above, so the rows sit together fairly.

| Reader | 10k | 50k | 100k | 500k | 1M | 5M | peak MB |
|---|---:|---:|---:|---:|---:|---:|---:|
| `json_decode()` | *3.4* | *17.4* | *34.5* | *178.4* | *359.0* | *1 798* | 7.1 → 3 546 |
| **PhpJsonChunk `Auto`** (default) | 4.8 | 23.5 | 47.5 | 239.5 | 474.2 | 2 347 | 0.16 |
| PhpJsonChunk `Kb8` | 5.8 | 27.5 | 54.8 | 281.3 | 562.8 | 2 764 | 0.11 |
| PhpJsonChunk `Kb16` | 5.1 | 25.4 | 51.7 | 255.1 | 511.7 | 2 543 | 0.11 |
| PhpJsonChunk `Kb32` | 5.0 | 24.0 | 49.3 | 242.9 | 487.6 | 2 469 | 0.13 |
| PhpJsonChunk `Kb64` | 4.7 | 23.5 | 47.0 | 236.9 | 471.3 | 2 356 | 0.16 |
| PhpJsonChunk `Kb128` | 4.7 | 23.1 | 46.2 | 232.1 | 463.4 | 2 333 | 0.27–0.29 |
| PhpJsonChunk `Kb256` | 4.7 | 22.8 | 46.3 | 230.7 | 459.9 | 2 322 | 0.52–0.55 |
| PhpJsonChunk `Kb512` | 4.8 | 23.0 | 46.7 | 229.8 | 460.7 | 2 303 | 1.02–1.04 |
| PhpJsonChunk `Mb1` | 4.6 | 23.0 | 46.1 | 229.1 | 461.8 | 2 292 | 1.10–2.05 |
| PhpJsonChunk `mapTo()`² | 9.7 | 47.9 | 96.7 | 477.8 | 956.6 | 4 802 | 0.16 |
| Symfony json-streamer² | 46.4 | 247.7 | 504.4 | 2 287 | 4 664 | 24 953 | 0.19–0.26 |
| JsonMachine | 98.5 | 491.6 | 973.3 | 4 910 | 10 344 | 51 678 | 0.31 |
| crocodile2u | 112.6 | 558.4 | 1 136 | 5 688 | 12 041 | 62 233 | 0.01 |
| Salsify¹ | 295.1 | 1 558 | 3 056 | 15 385 | 31 543 | 163 504 | 0.03–0.04 |
| JsonCollectionParser | 313.0 | 1 553 | 3 116 | 15 863 | 32 708 | 164 459 | 0.03–0.04 |
| JsonDecodeStream | 740.4 | 3 671 | 7 409 | 37 221 | 83 276 | 390 284 | 0.04 |

On records this small the block hardly moves the time — `Kb8` is 15 to 21 % behind, and everything
from 32 KB up is within a few percent — while memory goes from 0.11 MB to 2 MB. `Auto` stays at 64 KB on
such records and reads like `Kb64`. Where the block decides the time is large elements;
[measured there](docs/reading.md#block-size-memory-against-speed) with `php bin/benchmark-blocks.php`.

## An index, and workers side by side

Reproducible with:

```bash
php bin/benchmark-index.php --workers=1,2,4,6,8,12,16
```

The same five million records, in the same session as the tables above (twelve cores: six performance,
six efficiency):

| | time |
|---|---:|
| building the index — 4 929 checkpoints, saved as 94 KB | 2.24 s |
| `getNth(4_999_999)`, no index | 2.43 s |
| `readFrom($index, 4_999_999, 1)` | 0.0002 s |

One pass with every record encoded and hashed — light work, as any real handler's is at the least —
through `forEachInParallel()`, a call per record, and `readInParallel()`, a call per part:

| workers | `forEachInParallel()` | | `readInParallel()` | |
|---:|---:|---:|---:|---:|
| none (a plain read) | 4.27 s | | 4.27 s | |
| 1 | 5.07 s | 0.8× | 4.76 s | 0.9× |
| 2 | 2.57 s | 1.7× | 2.47 s | 1.7× |
| 4 | 1.31 s | 3.2× | 1.25 s | 3.4× |
| 6 | 0.91 s | 4.7× | 0.86 s | 5.0× |
| 8 | 0.79 s | 5.4× | 0.73 s | 5.8× |
| 12 | 0.64 s | 6.7× | 0.62 s | 6.9× |
| 16 | 0.66 s | 6.5× | 0.60 s | 7.1× |

It grows with the workers up to the cores and stops there. One worker is slower than a plain loop — a
fork, and with `forEachInParallel()` a call per record. A handler that waits on a database or the
network gains from more workers than cores; this one does not wait. The plain read is faster than it
was in 2.3.0 — 4.54 s then, 4.27 s now — since 2.4.0 hands values on without a generator in between, so the
multiples here are a little smaller and the times a little better.

### The same records as NDJSON

`indexValues()`, in the same run: the five million records one to a line, 404 MB.

| | time |
|---|---:|
| building the index — 5 000 checkpoints | 2.45 s |
| `readValues($path, 1, 4_999_999)`, no index | 2.60 s |
| `readFrom($index, 4_999_999, 1)` | 0.0007 s |

| workers, `readInParallel()` | time | against a plain read |
|---:|---:|---:|
| none (a plain `readValues()`) | 4.33 s | |
| 1 | 4.61 s | 0.9× |
| 2 | 2.49 s | 1.7× |
| 4 | 1.24 s | 3.5× |
| 6 | 0.88 s | 4.9× |
| 8 | 0.74 s | 5.9× |
| 12 | 0.60 s | 7.2× |
| 16 | 0.57 s | 7.6× |

A checkpoint every 1 000 lines exactly: since 2.2.0 the checkpoints due inside a batch of lines are
found in it, where before they fell only where a batch started.

### Building an NDJSON index with workers

`indexValues($path, workers: N)`, the same five million lines (404 MB), best of two — measured by hand
with 2.5.0 on 2026-11-23, at a load around five; there is no script for it, and it was not taken again:

| workers | building the index | against one process |
|---:|---:|---:|
| 1 | 2.32 s | |
| 2 | 1.37 s | 1.7× |
| 4 | 0.70 s | 3.3× |
| 6 | 0.48 s | 4.8× |
| 8 | 0.40 s | 5.8× |
| 12 | 0.34 s | 6.8× |

### `readValues()`: one to a line, and pretty-printed

```bash
php bin/benchmark-values.php
```

| 200 000 documents (16 MB one to a line) | 2.0.0 | 2.1.0 | 2.5.0 | 3.0.0 |
|---|---:|---:|---:|---:|
| one per line, `fgets()` + `json_decode()` | 88 ms | 84 ms | 85 ms | 87 ms |
| one per line, `readValues()` | 182 ms | 100 ms | 91 ms | 93 ms |
| pretty-printed one after another, `readValues()` | 205 ms | 180 ms | 184 ms | 189 ms |

2.0.0 measured from a copy of its source in the same session, load around fourteen; 2.1.0 and 2.5.0 on a
quiet machine, 3.0.0 in the session of the tables above, at a load of five to seven. Within one run 2.0.0 and 2.1.0 stood at 182 and 104 ms. 2.3.1 took the lines of a block
straight on to the reader, without gathering them first, and a line cut by the end of a block the fast
way too: what is left between `readValues()` and the plain loop is the generator.

A run with the machine busy gives less, and out of order: with another project's tests running beside
it, the first run of this session gave `forEachInParallel()` 3.8× at six workers and 3.6× at eight; the
tables above are the second. An earlier one, a virtual machine taking two cores, gave *less* at twelve
than at eight. The workers had no cores to run on. Measure on a quiet machine.

## Method

- Dataset: synthetic root-array JSON, identical for every parser, four fields per record:
  `{"id":1,"name":"test","surname":"test","createdAt":"2023-01-01T00:00:00.000Z"}`.
- Metric: wall-clock time around the **whole** read — constructing the reader, opening the file, and
  iterating every record to the end — plus the peak memory delta over that span. Nothing is amortised
  and nothing is sampled.
- No chunking: every parser is asked for one item at a time, which is the shape they all share.
- Each size is generated once and read by every parser in turn; run order is shuffled between runs.
- `json_decode()` is measured separately, one process per read, by `bin/benchmark-json-decode.php`, so
  a run that exhausts memory does not take the others with it; a second pass under a 512 MB limit gives
  the 512 MB column.

### What each parser is asked to do

Five of them hand back an array — or a `stdClass` — for every element, and the benchmark iterates all
of them: `PhpJsonChunk`, `JsonMachine`, `JsonDecodeStream`, `JsonCollectionParser` and
`crocodile2u/json-streamer`.

Two hand back an object of a class: `symfony/json-streamer` and `PhpJsonChunk` with `mapTo()`, both
building the same four-property `BenchmarkRecord`, and the benchmark reads a property of each, so that
Symfony's lazy objects are built rather than left as ghosts. Symfony needs PHP 8.2 or later and is left
out where it is not installed.

**`salsify/json-streaming-parser` is not doing the same work.** It is a SAX-style parser: it reports
events, and the benchmark's listener counts root-array elements without ever assembling one. Its
number is a floor — materialising the items would only add to it.

One difference that turned out not to matter: `JsonMachine` yields `stdClass` by default where the
others yield arrays. Re-measured with `ExtJsonDecoder(true)` so that it yields arrays too, 100k
records took 1 078 ms against 1 053 ms with objects — a 2% difference, which is noise at this scale
and not where the gap comes from.

## Compared against

- [`PhpJsonChunk`](https://github.com/michaelalexeevweb/php-json-chunk)
- [`JsonMachine`](https://github.com/halaxa/json-machine)
- [`crocodile2u/json-streamer`](https://packagist.org/packages/crocodile2u/json-streamer)
- [`symfony/json-streamer`](https://packagist.org/packages/symfony/json-streamer)
- [`salsify/json-streaming-parser`](https://github.com/salsify/jsonstreamingparser)
- [`MAXakaWIZARD/JsonCollectionParser`](https://github.com/MAXakaWIZARD/JsonCollectionParser)
- [`klkvsk/json-decode-stream`](https://github.com/klkvsk/json-decode-stream)
