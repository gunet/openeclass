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
 *  Weights are points and may be negative for choices. Accepted fill-in answers may be given as the
 *  teacher wrote the blank: 'colour | color' is split into alternatives as the platform splits it,
 *  and case, accents and spaces are handled by the comparison below.
 *
 * GRADING mirrors the platform (Exercise::insert_answer_records(), calculate_total_score()):
 *  - every weight counts with 2 decimals, rounded as the platform's database stores it (round2),
 *  - unique answer, true/false: weight of the chosen answer, 0 if none,
 *  - multiple answers: sum of the weights of the checked answers, a negative sum counts as 0,
 *  - matching: weight of each item whose chosen option is its correct option,
 *  - fill in: weight of each blank whose text equals one of its answers after canonicalizing
 *    whitespace (canonWs), type 7 also upper-cases and strips accents (removeAccents), equality
 *    is PHP's loose string comparison, so "00" equals "0" (looseEq),
 *  - the total is the sum of the questions' points, a negative total counts as 0.
 *
 * THE RESULT
 *  After grading and reporting to the LMS, the engine calls window.eclassQuizOnResult(result) if the
 *  page defines such a function, otherwise it shows an alert with points/total. result = {
 *    points: 7.5, total: 19, percent: 39,    // percent rounded to an integer, 0 when total is 0
 *    passed: false,                          // percent >= rawToPass
 *    questions: [{id, n (1-based position), type, weight, points}, ...]
 *  }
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

    /* grader per question type */
    var graders = {
        1: gradeChoice,
        2: gradeMultiple,
        3: gradeFill,
        4: gradeMatching,
        5: gradeChoice,
        7: gradeFill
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

    /* what is reported to the LMS, per flavorm, needs the package's APIWrapper.js */
    var adapters = {
        '2004': function (result, data) {
            if (!defined('doSetValue')) {
                return;
            }
            var score = result.percent;
            var oldScore = window.doGetValue('cmi.score.raw');
            window.doSetValue('cmi.score.max', result.total);
            window.doSetValue('cmi.score.min', 0);
            window.computeTime();
            if (score > oldScore) { // Update only if score is better than the previous time.
                window.doSetValue('cmi.score.raw', result.points);
            }
            var oldStatus = window.doGetValue('cmi.success_status');
            if (score >= data.rawToPass) {
                window.doSetValue('cmi.success_status', 'passed');
            } else if (oldStatus != 'passed') { // If passed once, never mark it as failed.
                window.doSetValue('cmi.success_status', 'failed');
            }
            window.doCommit();
            window.doTerminate();
        },
        '1.2': function (result, data) {
            if (!defined('doLMSSetValue')) {
                return;
            }
            var score = result.percent;
            var oldScore = window.doLMSGetValue('cmi.core.score.raw');
            window.doLMSSetValue('cmi.core.score.max', result.total);
            window.doLMSSetValue('cmi.core.score.min', 0);
            window.computeTime();
            if (score > oldScore) { // Update only if score is better than the previous time.
                window.doLMSSetValue('cmi.core.score.raw', result.points);
            }
            var mode = window.doLMSGetValue('cmi.core.lesson_mode');
            if (mode != 'review' && mode != 'browse') {
                var oldStatus = window.doLMSGetValue('cmi.core.lesson_status');
                if (score >= data.rawToPass) {
                    window.doLMSSetValue('cmi.core.lesson_status', 'passed');
                } else if (oldStatus != 'passed') { // If passed once, never mark it as failed.
                    window.doLMSSetValue('cmi.core.lesson_status', 'failed');
                }
            }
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
            adapters[String(data.flavor)](result, data);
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
        round2: round2
    };
})(window);
