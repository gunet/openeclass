{{--
    AI text generator for the editor of a course tool. Include it only when
    AITextGeneratorService is enabled for the course (AI_MODULE_TEXT_GENERATOR).

    It shows the editor's label with the AI button next to it, and the panel
    where the teacher writes notes for the AI; the editor itself goes after it.

    Parameters:
    - type: kind of text, a key of AITextGeneratorService::TEXT_TYPES
    - titleInput (optional): id of the input with the title the text is for;
      without it, the text is based only on the teacher's notes
    - text_editor: id of the editor (textarea) the text is written into
    - label: label of the editor
    - tooltip (optional): tooltip of the AI button
--}}
@php $aiPanelId = 'aiTextPanel_' . $text_editor; @endphp

<div class='col-12 d-flex justify-content-start align-items-center flex-wrap gap-2 mb-2'>
    <label for='{{ $text_editor }}' class='control-label-notes'>{{ $label }}</label>
    <span data-bs-toggle="tooltip" data-bs-title="{{ $tooltip ?? trans('langAIGenerateText') }}">
        <button style="min-width: 30px; max-width: 30px; height: 30px;" type='button' class='btn cancelAdminBtn btn-sm' data-bs-toggle='collapse' data-bs-target='#{{ $aiPanelId }}' aria-expanded='false' aria-controls='{{ $aiPanelId }}'>
            <i class='fa-solid fa-magic-wand-sparkles'></i>
        </button>
    </span>
</div>
<div class='col-12 collapse mb-3' id='{{ $aiPanelId }}'>
    <div class='card panelCard card-default p-3'>
        <label for='{{ $aiPanelId }}_notes' class='form-label'>{{ trans('langAITextNotes') }}</label>
        <textarea id='{{ $aiPanelId }}_notes' class='form-control' rows='3'></textarea>
        <small class='help-block'>{{ trans('langAITextNotesHelp') }}</small>
        <div class='d-flex justify-content-end mt-2'>
            <button type='button' class='btn submitAdminBtn btn-sm ai-text-generate'
                    data-type='{{ $type }}' data-title-input='{{ $titleInput ?? '' }}'
                    data-text-editor='{{ $text_editor }}' data-panel='{{ $aiPanelId }}'>{{ trans('langAIGenerate') }}</button>
        </div>
    </div>
</div>

<script type='text/javascript'>
    // Defined once, even if the partial is included for several editors on the page
    if (!window.aiTextGeneratorReady) {
        window.aiTextGeneratorReady = true;

        $(document).on('click', '.ai-text-generate', function() {
            var $btn = $(this);
            var titleInput = $btn.data('title-input');
            var editorId = $btn.data('text-editor');
            var panelId = $btn.data('panel');

            // The text is based on the title, the notes or both, so one of them is enough
            var title = titleInput ? ($('#' + titleInput).val() || '').trim() : '';
            var $notes = $('#' + panelId + '_notes');
            var notes = $notes.val().trim();
            if (!title && !notes) {
                alert('{{ js_escape(trans('langAITitleOrNotesRequired')) }}');
                $notes.focus();
                return;
            }

            var editor = (typeof tinyMCE !== 'undefined') ? tinyMCE.get(editorId) : null;
            var currentText = editor ? editor.getContent({format: 'text'}) : $('#' + editorId).val();
            if (currentText.trim() && !confirm('{{ js_escape(trans('langAIReplaceText')) }}')) {
                return;
            }

            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-2"></span>{{ js_escape(trans('langAIGeneratingText')) }}');

            $.ajax({
                url: '{{ $urlAppend }}modules/ai/text_generator.php?course={{ $course_code }}',
                type: 'POST',
                dataType: 'json',
                data: {
                    type: $btn.data('type'),
                    title: title,
                    notes: notes,
                    token: '{{ $_SESSION['csrf_token'] }}'
                },
                success: function(response) {
                    if (editor) {
                        editor.setContent(response.text);
                    } else {
                        $('#' + editorId).val(response.text);
                    }
                    bootstrap.Collapse.getOrCreateInstance(document.getElementById(panelId)).hide();
                },
                error: function(xhr) {
                    alert((xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : '{{ js_escape(trans('langAINotAvailable')) }}');
                },
                complete: function() {
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });
    }
</script>
