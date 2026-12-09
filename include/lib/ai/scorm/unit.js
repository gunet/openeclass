/*
 * Interactions of the unit pages of the SCORM packages made by AIScormGeneratorService.
 * Copied into every package; the SCORM calls are in APIWrapper.js and in calcScore() of each page.
 */
(function () {
    'use strict';

    function each(list, fn) {
        Array.prototype.forEach.call(list, fn);
    }

    // Flip cards turn on click (and Enter / Space, as they are buttons)
    function initCards() {
        each(document.querySelectorAll('.u-card'), function (card) {
            card.addEventListener('click', function () {
                var flipped = card.classList.toggle('is-flipped');
                card.setAttribute('aria-pressed', flipped ? 'true' : 'false');
            });
        });
    }

    // Knowledge checks: the first choice is final; it and the correct option are marked
    // and the explanation is shown (nothing is scored or sent to the LMS)
    function initChecks() {
        each(document.querySelectorAll('.u-check'), function (check) {
            var buttons = check.querySelectorAll('.u-choice');
            each(buttons, function (button) {
                button.addEventListener('click', function () {
                    var right = button.hasAttribute('data-correct');
                    each(buttons, function (other) {
                        other.disabled = true;
                        if (other.hasAttribute('data-correct')) {
                            other.classList.add('is-correct');
                        }
                    });
                    if (!right) {
                        button.classList.add('is-wrong');
                    }
                    check.classList.add(right ? 'is-right' : 'is-missed');
                    check.querySelector('.u-check-result').hidden = false;
                });
            });
        });
    }

    // Scenarios: every choice can be tried; the feedback of the chosen one is shown
    function initScenarios() {
        each(document.querySelectorAll('.u-scenario'), function (scenario) {
            var buttons = scenario.querySelectorAll('.u-choice');
            var feedback = scenario.querySelectorAll('.u-scenario-feedback');
            each(buttons, function (button) {
                button.addEventListener('click', function () {
                    var choice = button.getAttribute('data-choice');
                    each(buttons, function (other) {
                        other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
                    });
                    button.classList.add('is-tried');
                    each(feedback, function (panel) {
                        panel.hidden = panel.getAttribute('data-choice') !== choice;
                    });
                });
            });
        });
    }

    function init() {
        initCards();
        initChecks();
        initScenarios();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    /**
     * Called by calcScore() once the score is stored: locks the quiz, marks the correct
     * options (score above 0) and the wrong choices, shows the explanations and the result.
     */
    window.showQuizResult = function (text) {
        var form = document.getElementById('quiz');
        if (!form) {
            return;
        }
        each(form.querySelectorAll('input'), function (input) {
            var option = input.parentNode;
            if (parseFloat(input.value) > 0) {
                option.classList.add('is-correct');
            } else if (input.checked) {
                option.classList.add('is-wrong');
            }
        });
        each(form.querySelectorAll('input, button'), function (el) {
            el.disabled = true;
        });
        each(form.querySelectorAll('.u-feedback'), function (el) {
            el.hidden = false;
        });
        var result = document.getElementById('quiz-result');
        result.textContent = text;
        result.hidden = false;
    };
})();
