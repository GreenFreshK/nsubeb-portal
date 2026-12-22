# How to lay out questions for import

For teachers and subject developers. Open **Question bank**, then **Bring many**. Both sample files are on that page.

You can bring a text file (.txt), a Word file (.docx) or pasted text. All three use the same layout. You see every question first. Nothing is saved until you choose Save, and everything is saved as a draft. Up to 150 questions fit in one go.

## One question

```
1. Which of these numbers has 7 in the hundreds place?
A) 7,215
B) 4,721
C) 3,472
D) 1,547
ANSWER: B
EXPLANATION: In 4,721 the 7 stands for 700.
MARKS: 1
DIFFICULTY: easy
TOPIC: Place value
WEEK: 1
```

- Start each question with its number: `1.`, `2)` or `Question 3:`.
- Write options with a letter: `A)`, `A.` or `(A)`. Two to five options, in order.
- `ANSWER:` is always needed. The other lines may be left out.
- The explanation may run over several lines.

## Types

| Type | What to write | Example |
|---|---|---|
| One correct answer | Options and one letter | `ANSWER: B` |
| Several correct answers | Options and all the letters | `ANSWER: A, C` |
| True or false | `TYPE: true/false` | `ANSWER: TRUE` |
| Short answer | `TYPE: short answer`. Put a `|` between answers you accept | `ANSWER: denominator | the denominator` |
| Number | `TYPE: number`. Say how far off an answer may be | `ANSWER: 3.13` and `TOLERANCE: 0.01` |

Without a TYPE line the portal works the type out from the options and the answer.

A question with several correct answers earns its marks only when all of them are chosen and no wrong one. Capital letters and extra spaces do not matter in a short answer.

## Other lines

| Line | Meaning | If left out |
|---|---|---|
| `MARKS:` | Marks for the question | 1 |
| `DIFFICULTY:` | easy, medium or hard | medium |
| `TOPIC:` | Name of the topic | none |
| `WEEK:` | Week of the term, 1 to 20 | none |

You choose the class, subject and term once, on the page.

## Maths

Write maths as LaTeX between dollar signs: `$\frac{3}{4}$`, `$x^2$`, `$\sqrt{16}$`. For maths on its own line use `\[ ... \]`. The preview shows it as learners will see it. A formula with a mistake is reported in the preview.

## Pictures

Pictures come only from Word files. Put the picture in the question or in the option it belongs to, one picture each. Describe it in words: right-click the picture in Word, choose **View Alt Text**, and write what it shows. A picture without a description is reported, because some learners cannot see it.

## When something is wrong

The preview marks the question and says what to correct. Those questions are not saved; the good ones can be. Questions already in the bank are marked too.

Word files with macros or embedded objects are refused. Save a plain .docx.
