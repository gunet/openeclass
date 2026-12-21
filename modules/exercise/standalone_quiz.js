/*
 *  ========================================================================
 *  * Open eClass
 *  * E-learning and Course Management System
 *  * ========================================================================
 *  * Copyright 2003-2024, Greek Universities Network - GUnet
 *  *
 *  * Open eClass is an open platform distributed in the hope that it will
 *  * be useful (without any warranty), under the terms of the GNU (General
 *  * Public License) as published by the Free Software Foundation.
 *  * The full license can be read in "/info/license/license_gpl.txt".
 *  *
 *  * Contact address: GUnet Asynchronous eLearning Group
 *  *                  e-mail: info@openeclass.org
 *  * ========================================================================
 */

/*
 * Grading engine of a standalone quiz page (exported learning path exercises).
 *
 * THE PAGE
 *  - loads this file, and for SCORM reporting the package's APIWrapper.js before it,
 *  - defines the data block below as window.eclassQuiz (read when the student submits),
 *  - has one form input set per question, named after the question's "input" value (see below),
 *  - calls eclassQuizSubmit() from its submit button. A second call does nothing.
 *
 * THE DATA BLOCK
 *  window.eclassQuiz = {
 *    version: 1,
 *    flavor: '2004' | '1.2' | anything else,  // LMS calls: SCORM 2004 (also IMS CP), SCORM 1.2, none
 *    rawToPass: 50,                           // percent needed to pass
 *    total: 19,                               // sum of the question weights (the maximum score)
 *    lang: {score: 'Score', done: 'Exercise done ...'},   // texts of the result alert
 *    questions: [ question, ... ]             // in page order
 *  }
 *  question = {id: 12, type: T, weight: 2, input: 'q1', ...per type}, where id is any identifier
 *  passed back in the result, weight the question's maximum, input the name of its form inputs:
 *   T = 1 (unique answer), 5 (true/false): answers: [{id: 1, weight: 2}, {id: 2, weight: -1}, ...]
 *        inputs: radio buttons name=input, value = answer id
 *   T = 2 (multiple answers): answers as above
 *        inputs: check boxes name=input, value = answer id
 *   T = 4 (matching): items: [{id: 4, correct: 1, weight: 1}, ...]  (correct = id of the right option)
 *        inputs: one select per item name=input + '_' + item id, value = option id ('0' = none)
 *   T = 3 (fill in, strict), 7 (fill in, tolerant): blanks: [{answers: ['colour', 'color'], weight: 1}, ...]
 *        inputs: one text box per blank name=input + '_' + k, k = 1, 2, ... in blank order
 *   T = 8 (fill in from predefined answers): blanks: [{correct: 2, weight: 1}, {correct: null, weight: 0.5}, ...]
 *        (correct = the value of the option that earns the weight, null if no option does)
 *        inputs: one select per blank name=input + '_' + k, k = 1, 2, ... in blank order,
 *        value = option number 1, 2, ... in the order the teacher wrote them ('0' = nothing chosen)
 *   T = 9 (drag and drop text): blanks: [{number: 1, correct: [3], weight: 1}, {number: 2, correct: [], weight: 0.5}, ...]
 *        (number = the gap's number in the teacher's text, correct = the values of the options that earn
 *        the weight, empty if none does)
 *        inputs: one select per gap name=input + '_' + k, k = 1, 2, ... in page order, every select offers
 *        the same options, value = option number 1, 2, ... ('0' = nothing chosen)
 *   T = 11 (calculated), several stored answers: answers as for T = 1, weight = the points the platform
 *        gives when that answer is chosen (not always the answer's own weight, see GRADING)
 *        inputs: radio buttons name=input, value = answer id
 *   T = 11 (calculated), one stored answer: results: [{kind: 'int', value: '42', weight: 2}, ...]
 *        (every stored result in the platform's order, the weight is that of its answer. kind and value:
 *        'int' with its digits, 'float' with its shortest exact text or 'INF', '-INF', 'NAN', 'string'
 *        with the stored text, 'bool' with true or false, 'null' with null)
 *        inputs: one text box name=input
 *  Weights are points and may be negative for choices, drag and drop gaps and calculated answers.
 *  Accepted fill-in answers may be given as the teacher wrote the blank: 'colour | color' is split
 *  into alternatives as the platform splits it, and case, accents and spaces are handled by the
 *  comparison below.
 *
 * GRADING mirrors the platform (Exercise::insert_answer_records(), calculate_total_score()):
 *  - every weight counts with 2 decimals, rounded as the platform's database stores it (round2),
 *  - unique answer, true/false: weight of the chosen answer, 0 if none,
 *  - multiple answers: sum of the weights of the checked answers, a negative sum counts as 0,
 *  - matching: weight of each item whose chosen option is its correct option,
 *  - fill in: weight of each blank whose text equals one of its answers after canonicalizing
 *    whitespace (canonWs), type 7 also upper-cases and strips accents (removeAccents), equality
 *    is PHP's loose string comparison, so "00" equals "0" (looseEq),
 *  - fill in from predefined answers: weight of each blank whose chosen value is its correct value,
 *  - drag and drop text: weight of each gap number whose chosen value is one of its correct values,
 *    a number with several gaps on the page counts once, decided by its last gap,
 *  - calculated, radio buttons: weight of the chosen answer, 0 if none,
 *  - calculated, text box: 0 if empty or if the text contains '|'. Otherwise the text is trimmed
 *    (PHP's trim()), a blank text counts as null, '0' as the number 0, any other text has each ','
 *    replaced by '.' (fixFloat, the platform's fix_float()). It is then compared with every result
 *    using PHP 8's == (calcEquals, numeric strings compare as numbers, NAN equals nothing), and the
 *    weight of the last equal result counts. So the platform's exact equality holds: 1,75 and 1.750
 *    equal 1.75, 0.333 does not equal 1/3,
 *  - the total is the sum of the questions' points, a negative total counts as 0.
 *
 * THE RESULT
 *  After grading and reporting to the LMS, the engine calls window.eclassQuizOnResult(result) if the
 *  page defines such a function, otherwise it shows an alert with points/total. result = {
 *    points: 7.5, total: 19, percent: 39,    // percent rounded to an integer, 0 when total is 0
 *    passed: false,                          // percent >= rawToPass
 *    questions: [{id, n (1-based position), type, weight, points}, ...]
 *  }
 *  The result describes this submission only, what the LMS keeps is decided by the rules below.
 *
 * REPORTING TO THE LMS (once per page, before the hook or alert, through APIWrapper.js)
 *  The score is always the percent: raw = result.percent (an integer 0..100), min 0, max 100, and in
 *  SCORM 2004 also scaled = percent / 100. Points never reach the LMS. A page is "graded" when its
 *  total is above 0. Before writing, the engine reads the stored raw score and the stored status
 *  (2004: cmi.score.raw, cmi.success_status. 1.2: cmi.core.score.raw, cmi.core.lesson_status).
 *  An empty or non-numeric stored raw counts as no score, the stored raw is compared as a number,
 *  whatever produced it.
 *  - Best score wins: the score elements are written together (min, max, raw[, scaled]) only when the
 *    page is graded and there is no stored score or percent > stored raw, otherwise none is written.
 *  - A pass is never lost: the status reported is "passed" when this submission passes or the stored
 *    status is "passed", otherwise "failed".
 *  - SCORM 2004, graded: SetValue cmi.score.min 0, max 100, raw, scaled (if the score is written),
 *    then cmi.progress_measure 1, then cmi.completion_status "completed", then cmi.success_status
 *    "passed" or "failed".
 *  - SCORM 2004, total 0: cmi.progress_measure 1 and cmi.completion_status "completed" only: no score
 *    and no success status, except that a stored "passed" is written again after it (see below).
 *  - Progress: every SCORM 2004 submission is a finished attempt, so progress_measure is always 1
 *    (never a lower value), whether it passes, fails or has nothing to grade. SCORM 1.2 has no such
 *    element, an LMS that shows progress for 1.2 derives it from status and score.
 *  - SCORM 1.2, graded: SetValue cmi.core.score.min 0, max 100, raw (if the score is written), then
 *    cmi.core.lesson_status "passed" or "failed".
 *  - SCORM 1.2, total 0: cmi.core.lesson_status "completed" unless the stored status is "passed"
 *    (then nothing), no score.
 *  - Review and browse: when cmi.mode (2004) or cmi.core.lesson_mode (1.2) is "review" or "browse",
 *    neither score, progress nor status is written.
 *  - Every case then sets the session time (computeTime()), commits and terminates (LMSFinish).
 *  The order completion_status, success_status matters in eClass's own player: it keeps both in one
 *  field, so the last one written is what it stores, a stored "passed" is written again after
 *  completion_status for that reason. The rules apply within what the LMS treats as one attempt:
 *  an LMS that starts a new attempt with empty data gets a first submission (eClass's player reuses
 *  the module's progress row of the current learning path attempt). The package's manifest carries
 *  no mastery score and no completion threshold, so the LMS takes both statuses from the page
 *  (with a threshold, a SCORM 2004 LMS would derive completion from progress_measure 1: completed).
 *
 * window.eclassQuizEngine exposes quizGrade(data, doc), the graders and the comparison helpers.
 */

(function (window) {
    'use strict';

    var PHP_SPACE = ' \\t\\n\\r\\v\\f';
    var NUMERIC = new RegExp('^[' + PHP_SPACE + ']*[+-]?(?:[0-9]+(?:\\.[0-9]*)?|\\.[0-9]+)(?:[eE][+-]?[0-9]+)?[' + PHP_SPACE + ']*$');
    var INTEGER = /^[+-]?[0-9]+$/;
    var OUTER_SPACE = new RegExp('^[' + PHP_SPACE + ']+|[' + PHP_SPACE + ']+$', 'g');
    var ALTERNATIVES = new RegExp('[' + PHP_SPACE + ']*\\|[' + PHP_SPACE + ']*');     // preg_split('/\s*\|\s*/')

    // accented capitals replaced by remove_accents() after upper-casing
    var ACCENTS = {
        '\u0386': '\u0391', '\u0388': '\u0395', '\u038A': '\u0399', '\u0389': '\u0397', '\u038E': '\u03A5', '\u038C': '\u039F', '\u038F': '\u03A9', '\u03AA': '\u0399', '\u03AB': '\u03A5',
        '\u00C0': 'A', '\u00C1': 'A', '\u00C2': 'A', '\u00C3': 'A', '\u00C4': 'A', '\u00C7': 'C', '\u00D1': 'N', '\u00DD': 'Y',
        '\u00C8': 'E', '\u00C9': 'E', '\u00CA': 'E', '\u00CB': 'E', '\u00CC': 'I', '\u00CD': 'I', '\u00CE': 'I', '\u00CF': 'I',
        '\u00D2': 'O', '\u00D3': 'O', '\u00D4': 'O', '\u00D5': 'O', '\u00D6': 'O', '\u00D9': 'U', '\u00DA': 'U', '\u00DB': 'U', '\u00DC': 'U',
        '\u2019': "'", '\u2018': "'"
    };
    var ACCENTED = new RegExp('[' + Object.keys(ACCENTS).join('') + ']', 'g');

    /* points with 2 decimals as MySQL stores them in a FLOAT(11,2) column (truncate_float()):
       floor(x) + rint((x - floor(x)) * 100) / 100, rint rounding halves to even
       (0.125 -> 0.12, 0.155 -> 0.16, 1.055 -> 1.05, -2.865 -> -2.87) */
    function round2(x) {
        x = Number(x);
        if (!isFinite(x)) {
            return 0;
        }
        var whole = Math.floor(x), y = (x - whole) * 100;
        var cents = Math.floor(y), d = y - cents;
        if (d > 0.5 || (d === 0.5 && cents % 2 !== 0)) {
            cents += 1;
        }
        return Math.round((whole + cents / 100) * 100) / 100 + 0;
    }

    /* canonicalize_whitespace() of include/main_lib.php */
    function canonWs(s) {
        s = (s === null || s === undefined) ? '' : String(s);
        s = s.replace(/[\x00-\x08\x0C\x0E-\x1F\x7F]/g, '');
        s = s.replace(/^[ \t\n\r\x0B]+|[ \t\n\r\x0B]+$/g, '');     // PHP trim()
        s = s.replace(/\r\n|\n|\r/g, '\x01');
        s = s.replace(/[\t ]+/g, ' ');
        return s.split(' \x01 ').join('\n').split(' \x01').join('\n').split('\x01 ').join('\n').split('\x01').join('\n');
    }

    /* remove_accents() of include/main_lib.php: upper case, then the accented capitals it lists */
    function removeAccents(s) {
        s = (s === null || s === undefined) ? '' : String(s);
        return s.toUpperCase().replace(ACCENTED, function (c) { return ACCENTS[c]; });
    }

    /* a PHP numeric string as PHP 8 reads it for comparison, or null */
    function phpNumber(s) {
        if (!NUMERIC.test(s)) {
            return null;
        }
        var t = s.replace(OUTER_SPACE, '');
        if (INTEGER.test(t) && typeof BigInt === 'function') {
            var big = BigInt(t);
            if (big > BigInt('9223372036854775807')) {
                return {isLong: false, d: Number(t), oflow: 1};
            }
            if (big < BigInt('-9223372036854775808')) {
                return {isLong: false, d: Number(t), oflow: -1};
            }
            return {isLong: true, l: big, d: Number(big), oflow: 0};
        }
        if (INTEGER.test(t)) {
            return {isLong: true, l: Number(t), d: Number(t), oflow: 0};
        }
        return {isLong: false, d: Number(t), oflow: 0};
    }

    /* PHP 8 loose equality (==) of two strings, as in_array() applies it */
    function looseEq(a, b) {
        a = String(a);
        b = String(b);
        var x = phpNumber(a), y = phpNumber(b);
        if (!x || !y) {
            return a === b;
        }
        if (x.oflow !== 0 && x.oflow === y.oflow && x.d - y.d === 0) {
            return a === b;
        }
        if (!x.isLong || !y.isLong) {
            if (x.isLong) {
                if (y.oflow !== 0) {
                    return false;
                }
            } else if (y.isLong) {
                if (x.oflow !== 0) {
                    return false;
                }
            } else if (x.d === y.d && !isFinite(x.d)) {
                return a === b;
            }
            return x.d === y.d;
        }
        return x.l === y.l;
    }

    function elements(doc, name) {
        return doc.getElementsByName(name);
    }

    function valueOf(doc, name, empty) {
        var el = elements(doc, name)[0];
        return el ? String(el.value) : empty;
    }

    function answerWeight(q, id) {
        for (var i = 0; i < (q.answers || []).length; i++) {
            if (String(q.answers[i].id) === String(id)) {
                return round2(q.answers[i].weight);
            }
        }
        return 0;
    }

    /* unique answer, true/false */
    function gradeChoice(q, doc) {
        var els = elements(doc, q.input);
        for (var i = 0; i < els.length; i++) {
            if (els[i].checked) {
                return answerWeight(q, els[i].value);
            }
        }
        return 0;
    }

    /* multiple answers: a negative question counts as 0 */
    function gradeMultiple(q, doc) {
        var els = elements(doc, q.input), sum = 0;
        for (var i = 0; i < els.length; i++) {
            if (els[i].checked) {
                sum += answerWeight(q, els[i].value);
            }
        }
        return Math.max(round2(sum), 0);
    }

    /* matching */
    function gradeMatching(q, doc) {
        var sum = 0, items = q.items || [];
        for (var i = 0; i < items.length; i++) {
            if (looseEq(String(items[i].correct), valueOf(doc, q.input + '_' + items[i].id, '0'))) {
                sum += round2(items[i].weight);
            }
        }
        return round2(sum);
    }

    /* fill in the blanks, strict (3) or tolerant (7) */
    function gradeFill(q, doc) {
        var tolerant = Number(q.type) === 7;
        var canon = function (s) { return canonWs(tolerant ? removeAccents(s) : s); };
        var sum = 0, blanks = q.blanks || [];
        for (var k = 0; k < blanks.length; k++) {
            var choice = canon(valueOf(doc, q.input + '_' + (k + 1), ''));
            var answers = [];
            for (var a = 0; a < (blanks[k].answers || []).length; a++) {
                answers = answers.concat(String(blanks[k].answers[a]).split(ALTERNATIVES));
            }
            for (var j = 0; j < answers.length; j++) {
                if (looseEq(choice, canon(answers[j]))) {
                    sum += round2(blanks[k].weight);
                    break;
                }
            }
        }
        return round2(sum);
    }

    /* fill in from predefined answers (8): one select per blank */
    function gradePredefined(q, doc) {
        var sum = 0, blanks = q.blanks || [];
        for (var k = 0; k < blanks.length; k++) {
            var correct = blanks[k].correct;
            if (correct !== null && correct !== undefined &&
                    valueOf(doc, q.input + '_' + (k + 1), '') === String(correct)) {
                sum += round2(blanks[k].weight);
            }
        }
        return round2(sum);
    }

    /* drag and drop text (9): one select per gap. The platform keeps one word per gap number, the last
       one posted, so a number that has several gaps is decided by the last of them */
    function gradeDragDrop(q, doc) {
        var points = {}, numbers = [], blanks = q.blanks || [], sum = 0, k, i;
        for (k = 0; k < blanks.length; k++) {
            var key = 'n' + blanks[k].number, chosen = valueOf(doc, q.input + '_' + (k + 1), '0'), right = false;
            for (i = 0; i < (blanks[k].correct || []).length; i++) {
                if (String(blanks[k].correct[i]) === chosen) {
                    right = true;
                }
            }
            if (!Object.prototype.hasOwnProperty.call(points, key)) {
                numbers.push(key);
            }
            points[key] = right ? round2(blanks[k].weight) : 0;
        }
        for (i = 0; i < numbers.length; i++) {
            sum += points[numbers[i]];
        }
        return round2(sum);
    }

    /* fix_float() of include/main_lib.php: PHP's trim(), null if nothing is left, the number 0 for '0',
       otherwise the text with each ',' replaced by '.' */
    function fixFloat(s) {
        s = String(s).replace(/^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, '');
        if (s === '') {
            return null;
        }
        return s === '0' ? 0 : s.split(',').join('.');
    }

    /* a stored float result as a number */
    function calcFloat(v) {
        return v === 'INF' ? Infinity : v === '-INF' ? -Infinity : v === 'NAN' ? NaN : Number(v);
    }

    /* PHP 8's user == result, user being what fixFloat() returns, result a {kind, value} of the data block */
    function calcEquals(user, r) {
        var kind = r.kind, v = r.value, n;
        if (kind === 'float' && v === 'NAN') {
            return false;
        }
        if (user === null || user === 0) {
            // null and the number 0 against null, a boolean or a number: compared as booleans or numbers
            if (kind === 'null') {
                return true;
            }
            if (kind === 'bool') {
                return v === false;
            }
            if (kind === 'int' || kind === 'float') {
                return calcFloat(String(v)) === 0;
            }
            if (kind !== 'string') {
                return false;
            }
            // against a string: null equals '' only, the number 0 equals a numeric string of value 0
            if (user === null) {
                return v === '';
            }
            n = phpNumber(String(v));
            return n !== null && n.d === 0;
        }
        // a text
        if (kind === 'bool') {
            return v === true;
        }
        if (kind === 'float') {
            n = phpNumber(user);
            // a text that is not numeric is compared with the float as PHP writes it, which only INF can equal
            return n === null ? (user === v && (v === 'INF' || v === '-INF')) : n.d === calcFloat(v);
        }
        if (kind === 'int') {
            // as integers if the text is one PHP can hold, otherwise as floats, a text that is not numeric
            // is compared with the integer's digits
            n = phpNumber(user);
            var m = phpNumber(String(v));
            if (n === null || m === null) {
                return user === String(v);
            }
            return (n.isLong && m.isLong) ? n.l === m.l : n.d === m.d;
        }
        return kind === 'string' && looseEq(user, String(v));
    }

    /* calculated (11): radio buttons as unique answer, or one text box graded as the platform grades it */
    function gradeCalculated(q, doc) {
        if (!q.results) {
            return gradeChoice(q, doc);
        }
        var typed = valueOf(doc, q.input, ''), points = 0;
        if (typed === '' || typed.indexOf('|') !== -1) {
            return 0;
        }
        var user = fixFloat(typed);
        for (var i = 0; i < q.results.length; i++) {
            if (calcEquals(user, q.results[i])) {
                points = round2(q.results[i].weight);
            }
        }
        return points;
    }

    /* grader per question type */
    var graders = {
        1: gradeChoice,
        2: gradeMultiple,
        3: gradeFill,
        4: gradeMatching,
        5: gradeChoice,
        7: gradeFill,
        8: gradePredefined,
        9: gradeDragDrop,
        11: gradeCalculated
    };

    /* grade the answers given in doc, returns the result passed to eclassQuizOnResult() */
    function quizGrade(data, doc) {
        doc = doc || window.document;
        var questions = data.questions || [], out = [], points = 0;
        for (var i = 0; i < questions.length; i++) {
            var q = questions[i];
            var grader = graders[q.type];
            var p = grader ? grader(q, doc) : 0;
            points += p;
            out.push({id: q.id, n: i + 1, type: q.type, weight: round2(q.weight), points: p});
        }
        points = Math.max(round2(points), 0);
        var total = round2(data.total);
        var percent = total > 0 ? Math.max(Math.round(points * 100 / total), 0) : 0;
        return {
            points: points,
            total: total,
            percent: percent,
            passed: percent >= Number(data.rawToPass),
            questions: out
        };
    }

    function defined(name) {
        return typeof window[name] === 'function';
    }

    /* a score read back from the LMS as a number, null when empty or not a number */
    function storedNumber(v) {
        var s = (v === null || v === undefined) ? '' : String(v).replace(/^\s+|\s+$/g, '');
        var n = s === '' ? NaN : Number(s);
        return isFinite(n) ? n : null;
    }

    /* what this submission reports, given what the LMS holds (see REPORTING TO THE LMS) */
    function reportPlan(result, oldRaw, oldStatus) {
        var graded = Number(result.total) > 0;
        var old = storedNumber(oldRaw);
        var oldPassed = String(oldStatus || '').toLowerCase() === 'passed';
        return {
            graded: graded,
            writeScore: graded && (old === null || result.percent > old),
            passed: graded && (result.passed || oldPassed),
            oldPassed: oldPassed
        };
    }

    function reviewing(mode) {
        return mode === 'review' || mode === 'browse';
    }

    /* what is reported to the LMS, per flavor, needs the package's APIWrapper.js */
    var adapters = {
        '2004': function (result) {
            if (!defined('doSetValue')) {
                return;
            }
            if (!reviewing(window.doGetValue('cmi.mode'))) {
                var plan = reportPlan(result, window.doGetValue('cmi.score.raw'), window.doGetValue('cmi.success_status'));
                if (plan.writeScore) {
                    window.doSetValue('cmi.score.min', 0);
                    window.doSetValue('cmi.score.max', 100);
                    window.doSetValue('cmi.score.raw', result.percent);
                    window.doSetValue('cmi.score.scaled', result.percent / 100);
                }
                // a submission is a finished attempt, passed, failed or ungraded
                window.doSetValue('cmi.progress_measure', 1);
                // eClass's player stores both statuses in one field, the last one written wins
                window.doSetValue('cmi.completion_status', 'completed');
                if (plan.graded) {
                    window.doSetValue('cmi.success_status', plan.passed ? 'passed' : 'failed');
                } else if (plan.oldPassed) {
                    window.doSetValue('cmi.success_status', 'passed');
                }
            }
            window.computeTime();
            window.doCommit();
            window.doTerminate();
        },
        '1.2': function (result) {
            if (!defined('doLMSSetValue')) {
                return;
            }
            if (!reviewing(window.doLMSGetValue('cmi.core.lesson_mode'))) {
                var plan = reportPlan(result, window.doLMSGetValue('cmi.core.score.raw'), window.doLMSGetValue('cmi.core.lesson_status'));
                if (plan.writeScore) {
                    window.doLMSSetValue('cmi.core.score.min', 0);
                    window.doLMSSetValue('cmi.core.score.max', 100);
                    window.doLMSSetValue('cmi.core.score.raw', result.percent);
                }
                if (plan.graded) {
                    window.doLMSSetValue('cmi.core.lesson_status', plan.passed ? 'passed' : 'failed');
                } else if (!plan.oldPassed) {
                    window.doLMSSetValue('cmi.core.lesson_status', 'completed');
                }
            }
            window.computeTime();
            window.doLMSCommit();
            window.doLMSFinish();
        }
    };

    var submitted = false;

    /* the page's submit button: grade, report to the LMS, then hand over or show the result */
    function submit() {
        var data = window.eclassQuiz;
        if (submitted || !data) {
            return;
        }
        var result = quizGrade(data, window.document);
        if (adapters.hasOwnProperty(String(data.flavor))) {
            adapters[String(data.flavor)](result);
        }
        submitted = true;
        if (defined('eclassQuizOnResult')) {
            window.eclassQuizOnResult(result);
        } else {
            var lang = data.lang || {};
            window.alert((lang.score || '') + ' :\n' + result.points + '/' + result.total + '\n' + (lang.done || ''));
        }
    }

    window.eclassQuizSubmit = submit;
    window.eclassQuizEngine = {
        quizGrade: quizGrade,
        graders: graders,
        canonWs: canonWs,
        removeAccents: removeAccents,
        looseEq: looseEq,
        round2: round2,
        fixFloat: fixFloat,
        calcEquals: calcEquals
    };
})(window);
