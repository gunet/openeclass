<?php

require_once __DIR__ . '/AIService.php';

class AIThemeCreatorService extends AIService {

    /*
     * Τα κλειδιά του $theme_options_styles (βλ. theme_initialization() στο include/lib/theme.php),
     * ομαδοποιημένα ανά κατηγορία, με σύντομη αγγλική περιγραφή (έως 5 λέξεις) για εξοικονόμηση tokens.
     * Στο τέλος κάθε περιγραφής δηλώνεται ο τύπος τιμής (αφαιρείται πριν σταλεί στο AI):
     *   (color)  : CSS χρώμα, π.χ. #ffffff ή rgba(255,255,255,1)
     *   (image)  : όνομα αρχείου εικόνας στο courses/theme_data/{theme_id}/
     *   (toggle) : αν οριστεί (οποιαδήποτε τιμή) ενεργοποιείται η λειτουργία
     *   (number) : ακέραια τιμή
     *   (option) : μία από τις προκαθορισμένες τιμές
     */

    // Γενική εμφάνιση πλατφόρμας (body, διάταξη, κύριο περιεχόμενο)
    const style_types_general = [
        'bgColor' => 'Page body background (color)',
        'bgImage' => 'Page body background image (image)',
        'bgType' => 'Background image display: stretch/fix (option)',
        'bgOpacityImage' => 'Color overlay on background image (toggle)',
        'faviconUpload' => 'Browser tab favicon (image)',
        'view_platform' => 'Layout: boxed or fluid (option)',
        'fluidContainerWidth' => 'Max content width in px (number)',
        'bgColorContentPlatform' => 'Main content area background (color)',
        'EnableBorderSidesOfMain' => 'Side borders on main content (toggle)',
        'borderColorContentPlatformLeftRight' => 'Main content side borders (color)',
        'enable_aside_main_cards' => 'Card-style menu and content (toggle)',
        'enable_aside_main_cards_no_border_radius' => 'Small card corner radius (toggle)',
        'bgColorSectionContainers' => 'Section containers background (color)',
        'bgBorderColorSectionContainers' => 'Section containers border (color)',
        'bgColorBreadcrumb' => 'Breadcrumb background (color)',
        'BorderColorBreadcrumb' => 'Breadcrumb border (color)',
        'openeclassBanner' => 'Hide Open eClass banner (toggle)',
        'BgColorLinkBanner' => 'Banner link background (color)',
        'contactUpload' => 'Contact page background (image)',
    ];

    // Τυπογραφία - χρώματα κειμένων
    const style_types_typography = [
        'ColorHyperTexts' => 'Main text and headings (color)',
        'ColorMutedTexts' => 'Muted secondary text (color)',
        'ColorRedText' => 'Danger/error text (color)',
        'ColorGreenText' => 'Success text (color)',
        'ColorBlueText' => 'Primary/info text (color)',
        'ColorOrangeText' => 'Warning text (color)',
    ];

    // Σύνδεσμοι (links) πλατφόρμας
    const style_types_links = [
        'linkColor' => 'Links (color)',
        'linkHoverColor' => 'Links on hover (color)',
        'linkDeleteColor' => 'Delete links (color)',
    ];

    // Header (κεφαλίδα)
    const style_types_header = [
        'BgColorWrapperHeader' => 'Header background (color)',
        'linkColorHeader' => 'Header links and icons (color)',
        'linkHoverColorHeader' => 'Header links on hover (color)',
        'linkActiveBgColorHeader' => 'Header active link background (color)',
        'linkActiveColorHeader' => 'Header active link text (color)',
        'HoveredActiveLinkColorHeader' => 'Header active link hover (color)',
        'shadowHeader' => 'Remove header shadow (toggle)',
        'enableBoxLogo' => 'Logo inside a box (toggle)',
        'BgColorContainerLogo' => 'Header logo box background (color)',
        'imageUpload' => 'Logo for large screens (image)',
        'imageUploadSmall' => 'Logo for small screens (image)',
    ];

    // Footer (υποσέλιδο)
    const style_types_footer = [
        'bgColorWrapperFooter' => 'Footer background (color)',
        'linkColorFooter' => 'Footer links (color)',
        'linkHoverColorFooter' => 'Footer links on hover (color)',
        'linkCopyrightColorFooter' => 'Footer copyright text (color)',
        'linkCopyrightHoverColorFooter' => 'Footer copyright on hover (color)',
        'imageUploadFooter' => 'Footer logo (image)',
    ];

    // Αρχική σελίδα (jumbotron, κείμενο εισαγωγής, ανακοινώσεις, στατιστικά, δημοφιλή μαθήματα)
    const style_types_homepage = [
        'loginJumbotronBgColor' => 'Homepage jumbotron gradient, outer (color)',
        'loginJumbotronRadialBgColor' => 'Homepage jumbotron gradient, center (color)',
        'loginImg' => 'Homepage jumbotron background (image)',
        'JumbotronWithVideo' => 'Jumbotron video background (toggle)',
        'maxHeightJumbotron' => 'Jumbotron height in px (number)',
        'MaxHeightMaxScreenJumbotron' => 'Full-screen height jumbotron (toggle)',
        'MaxHeightHalfMaxScreenJumbotron' => 'Half-screen height jumbotron (toggle)',
        'loginTextColor' => 'Jumbotron intro text (color)',
        'loginTextBgColor' => 'Jumbotron intro box background (color)',
        'loginTextBgColorSmallScreen' => 'Intro box background, small screens (color)',
        'maxWidthTextJumbotron' => 'Intro box max width px (number)',
        'PositionJumbotronText' => 'Intro text position: 0/1/2 (option)',
        'introTextCenterPos' => 'Center jumbotron intro text (toggle)',
        'BgColorAnnouncementHomepage' => 'Announcements section gradient start (color)',
        'BgColorAnnouncementHomepage_gr' => 'Announcements section gradient end (color)',
        'BgColorAnnouncementHomepageLink' => 'Announcement item background (color)',
        'BgBorderColorAnnouncementHomepageLink' => 'Announcement item bottom border (color)',
        'clColorAnnouncementHomepageLinkElement' => 'Announcement title links (color)',
        'clHoveredColorAnnouncementHomepageLinkElement' => 'Announcement title links hover (color)',
        'TextColorAnnouncementHomepage' => 'Announcements section text (color)',
        'bgCardAnnouncementDate' => 'Announcement date card background (color)',
        'TextColorCardAnnouncementDate' => 'Announcement date card text (color)',
        'AddPaddingAnnouncementsListGroup' => 'Padding on announcements list (toggle)',
        'BgColorStatisticsHomepage' => 'Statistics section gradient start (color)',
        'BgColorStatisticsHomepage_gr' => 'Statistics section gradient end (color)',
        'TextColorStatisticsHomepage' => 'Statistics section text (color)',
        'BgColorPopularCoursesHomepage' => 'Popular courses gradient start (color)',
        'BgColorPopularCoursesHomepage_gr' => 'Popular courses gradient end (color)',
        'TextColorPopularCoursesHomepage' => 'Popular courses section text (color)',
        'BgColorTextsHomepage' => 'Homepage texts gradient start (color)',
        'BgColorTextsHomepage_gr' => 'Homepage texts gradient end (color)',
        'TextColorTextsHomepage' => 'Homepage texts section text (color)',
    ];

    // Σελίδα σύνδεσης (login)
    const style_types_login = [
        'loginImgL' => 'Login page side image (image)',
        'loginBgImage' => 'Login page background (image)',
        'FormLoginPlacement' => 'Login form placement: center-position (option)',
        'BgColorCardLogin' => 'Login card background (color)',
        'BgBorderColorCardLogin' => 'Login card border (color)',
        'textColorCardLogin' => 'Login card text (color)',
        'linkColorCardLogin' => 'Login card links (color)',
        'linkHoverColorCardLogin' => 'Login card links hover (color)',
        'bgColorLoginButton' => 'Login button background (color)',
        'textColorLoginButton' => 'Login button text (color)',
        'bgHoverColorLoginButton' => 'Login button hover background (color)',
    ];

    // Χαρτοφυλάκιο χρήστη (portfolio)
    const style_types_portfolio = [
        'BriefProfilePortfolioBgColor' => 'Portfolio profile gradient start (color)',
        'BriefProfilePortfolioBgColor_gr' => 'Portfolio profile gradient end (color)',
        'imageUploadBriefProfilePortfolio' => 'Portfolio profile background (image)',
        'BriefProfilePortfolioTextColor' => 'Portfolio profile text (color)',
        'bgColorContainerPortfolioInfo' => 'Portfolio info container background (color)',
        'bgColorSectionPortfolioBtns' => 'Portfolio buttons section background (color)',
        'bgColorContainerPortfolioButtons' => 'Portfolio buttons container background (color)',
        'bgColorPortfolioButtons' => 'Portfolio buttons background (color)',
        'textColorPortfolioButtons' => 'Portfolio buttons text/icons (color)',
        'bgHoverColorPortfolioButtons' => 'Portfolio buttons hover background (color)',
        'BgColorWrapperPortfolioCourses' => 'Portfolio courses section background (color)',
    ];

    // Σελίδα μαθήματος (αριστερό μενού, κύρια στήλη, ενότητες)
    const style_types_course = [
        'leftNavBgColor' => 'Course left menu background (color)',
        'leftNavBgColorSmallScreen' => 'Left menu background, small screens (color)',
        'leftMenuFontColor' => 'Left menu category headings (color)',
        'leftMenuHoverFontColor' => 'Left menu headings hover (color)',
        'leftSubMenuFontColor' => 'Left menu tool links (color)',
        'leftSubMenuHoverFontColor' => 'Left menu tool links hover (color)',
        'leftSubMenuHoverBgColor' => 'Left menu tool hover background (color)',
        'leftMenuSelectedBgColor' => 'Left menu active tool background (color)',
        'leftMenuSelectedLinkColor' => 'Left menu active tool text (color)',
        'RightColumnCourseBgColor' => 'Course main column background (color)',
        'RightColumnCourseBgImage' => 'Course main column background (image)',
        'BorderLeftToRightColumnCourseBgColor' => 'Main column left border (color)',
        'AboutChatContainer' => 'Course chat container background (color)',
        'AboutBorderChatContainer' => 'Course chat container border (color)',
        'AboutChatContainerBoxShadow' => 'Course chat container shadow (color)',
        'AboutCourseInfoContainer' => 'Course info container background (color)',
        'AboutBorderCourseInfoContainer' => 'Course info container border (color)',
        'AboutCourseInfoContainerBoxShadow' => 'Course info container shadow (color)',
        'AboutUnitsContainer' => 'Course units container background (color)',
        'AboutBorderUnitsContainer' => 'Course units container border (color)',
        'AboutUnitsContainerBoxShadow' => 'Course units container shadow (color)',
        'bgContainerImportantAnnouncement' => 'Important announcement background (color)',
        'clContainerImportantAnnouncement' => 'Important announcement text (color)',
        'clLinkImportantAnnouncement' => 'Important announcement links (color)',
        'clHoveredLinkImportantAnnouncement' => 'Important announcement links hover (color)',
    ];

    // Κουμπιά (Buttons)
    const style_types_buttons = [
        'buttonBgColor' => 'Primary button background (color)',
        'buttonHoverBgColor' => 'Primary button hover background (color)',
        'buttonTextColor' => 'Primary button text (color)',
        'bgWhiteButtonColor' => 'Secondary button background (color)',
        'whiteButtonTextColor' => 'Secondary button text (color)',
        'whiteButtonBorderTextColor' => 'Secondary button border (color)',
        'whiteButtonHoveredTextColor' => 'Secondary button hover text (color)',
        'whiteButtonHoveredBorderTextColor' => 'Secondary button hover border (color)',
        'whiteButtonHoveredBgColor' => 'Secondary button hover background (color)',
        'bgDeleteButtonColor' => 'Delete button background (color)',
        'clDeleteButtonColor' => 'Delete button text (color)',
        'bgHoveredDeleteButtonColor' => 'Delete button hover background (color)',
        'clHoveredDeleteButtonColor' => 'Delete button hover text (color)',
        'bgSuccessButtonColor' => 'Success button background (color)',
        'clSuccessButtonColor' => 'Success button text (color)',
        'bgHoveredSuccessButtonColor' => 'Success button hover background (color)',
        'clHoveredSuccessButtonColor' => 'Success button hover text (color)',
        'bgHelpButtonColor' => 'Help button background (color)',
        'clHelpButtonColor' => 'Help button text/icon (color)',
        'bgHoveredHelpButtonColor' => 'Help button hover background (color)',
        'clHoveredHelpButtonColor' => 'Help button hover text (color)',
    ];

    // Ειδοποιήσεις (Alerts)
    const style_types_alerts = [
        'bgAlertInfo' => 'Info alert background (color)',
        'clAlertInfo' => 'Info alert text (color)',
        'borderClAlertInfo' => 'Info alert border (color)',
        'clLinkAlertInfo' => 'Info alert links (color)',
        'clLinkHoveredAlertInfo' => 'Info alert links hover (color)',
        'bgAlertWarning' => 'Warning alert background (color)',
        'clAlertWarning' => 'Warning alert text (color)',
        'borderClAlertWarning' => 'Warning alert border (color)',
        'clLinkAlertWarning' => 'Warning alert links (color)',
        'clLinkHoveredAlertWarning' => 'Warning alert links hover (color)',
        'bgAlertSuccess' => 'Success alert background (color)',
        'clAlertSuccess' => 'Success alert text (color)',
        'borderClAlertSuccess' => 'Success alert border (color)',
        'clLinkAlertSuccess' => 'Success alert links (color)',
        'clLinkHoveredAlertSuccess' => 'Success alert links hover (color)',
        'bgAlertDanger' => 'Danger alert background (color)',
        'clAlertDanger' => 'Danger alert text (color)',
        'borderClAlertDanger' => 'Danger alert border (color)',
        'clLinkAlertDanger' => 'Danger alert links (color)',
        'clLinkHoveredAlertDanger' => 'Danger alert links hover (color)',
    ];

    // Καρτέλες (Tabs)
    const style_types_tabs = [
        'clTabs' => 'Tabs text (color)',
        'clHoveredTabs' => 'Tabs text on hover (color)',
        'clActiveTabs' => 'Active tab text and underline (color)',
    ];

    // Accordions
    const style_types_accordions = [
        'clAccordions' => 'Accordion headings text (color)',
        'clBorderBottomAccordions' => 'Accordion bottom border (color)',
        'clHoveredAccordions' => 'Accordion headings hover (color)',
        'clActiveAccordions' => 'Open accordion heading text (color)',
    ];

    // Λίστες (List group)
    const style_types_list_group = [
        'bgLists' => 'List items background (color)',
        'clBorderBottomLists' => 'List items bottom border (color)',
        'clLists' => 'List items text/links (color)',
        'clHoveredLists' => 'List items links hover (color)',
        'AddPaddingListGroup' => 'Padding on list items (toggle)',
    ];

    // Κάρτες (Cards / Panels)
    const style_types_cards = [
        'BgPanels' => 'Cards background (color)',
        'clBorderPanels' => 'Cards border (color)',
        'bgBorderHoveredPanels' => 'Cards hover background (color)',
        'clHoveredTextPanels' => 'Cards hover text (color)',
        'BoxShadowPanels' => 'Cards shadow (color)',
        'bgHoveredBoxShadowPanels' => 'Cards hover shadow (color)',
        'BgCommentsPanels' => 'Comment cards background (color)',
        'clBorderBgCommentsPanels' => 'Comment cards border (color)',
        'BgQuestionnairePanels' => 'Questionnaire cards background (color)',
        'clBorderQuestionnairePanels' => 'Questionnaire cards border (color)',
        'BgReportsPanels' => 'Report cards background (color)',
        'clBorderReportsPanels' => 'Report cards border (color)',
        'BgProgressActivitiesPanels' => 'Progress activity cards background (color)',
        'clBorderProgressActivitiesPanels' => 'Progress activity cards border (color)',
        'BgExercisesPanels' => 'Exercise cards background (color)',
        'clBorderExercisesPanels' => 'Exercise cards border (color)',
    ];

    // Φόρμες (Forms)
    const style_types_forms = [
        'BgForms' => 'Forms background (color)',
        'BgBorderForms' => 'Forms border (color)',
        'FormsBoxShadow' => 'Forms shadow (color)',
        'AddPaddingFormWrapper' => 'Padding inside forms (toggle)',
        'clLabelForms' => 'Form field labels (color)',
        'clRequiredFieldForm' => 'Required field asterisk (color)',
        'widthOfForm' => 'Custom form width beside image (toggle)',
        'sliderWidthImgForm' => 'Form side image width % (number)',
        'strechedImgOfForm' => 'Show image beside forms (toggle)',
        'TypeImageForm' => 'Form image: fixed/repeated/streched (option)',
    ];

    // Radio buttons
    const style_types_radios = [
        'BgRadios' => 'Radio buttons background (color)',
        'BgBorderRadios' => 'Radio buttons border (color)',
        'ClRadios' => 'Radio buttons label (color)',
        'BgClRadios' => 'Checked radio button (color)',
        'ClIconRadios' => 'Checked radio button icon (color)',
        'ClInactiveRadios' => 'Disabled radio buttons text (color)',
    ];

    // Checkboxes
    const style_types_checkboxes = [
        'BgCheckboxes' => 'Checkboxes background (color)',
        'BgBorderCheckboxes' => 'Checkboxes border (color)',
        'ClCheckboxes' => 'Checkboxes label (color)',
        'BgActiveCheckboxes' => 'Checked checkbox background (color)',
        'ClActiveCheckboxes' => 'Checked checkbox text (color)',
        'ClIconCheckboxes' => 'Checked checkbox tick icon (color)',
        'ClInactiveCheckboxes' => 'Disabled checkboxes text (color)',
    ];

    // Πεδία εισαγωγής (Inputs)
    const style_types_inputs = [
        'BgInput' => 'Input fields background (color)',
        'clBorderInput' => 'Input fields border (color)',
        'clInputText' => 'Input fields text (color)',
        'ColorFocus' => 'Focus outline on elements (color)',
        'boxShadowInputSelect' => 'Input/select focus shadow (color)',
    ];

    // Λίστες επιλογής (Select)
    const style_types_select = [
        'BgSelect' => 'Select boxes background (color)',
        'clBorderSelect' => 'Select boxes border (color)',
        'clOptionSelect' => 'Select options text (color)',
        'bgHoveredSelectOption' => 'Select option hover background (color)',
        'clHoveredSelectOption' => 'Select option hover text (color)',
        'bgOptionSelected' => 'Selected option background (color)',
        'clOptionSelected' => 'Selected option text (color)',
    ];

    // Επεξεργαστής κειμένου (Text editor)
    const style_types_text_editor = [
        'BgTextEditor' => 'Text editor background (color)',
        'BgBorderTextEditor' => 'Text editor border (color)',
        'ClTextEditor' => 'Text editor text/icons (color)',
    ];

    // Αναδυόμενα παράθυρα (Modals)
    const style_types_modals = [
        'BgModal' => 'Modals background (color)',
        'clBorderModal' => 'Modals border (color)',
        'clTextModal' => 'Modals text (color)',
        'clDeleteIconModal' => 'Delete modal icon (color)',
        'clXmarkModal' => 'Modal close X icon (color)',
    ];

    // Πίνακες (Tables)
    const style_types_tables = [
        'BgTables' => 'Tables background (color)',
        'BgBorderBottomRowTables' => 'Table rows bottom border (color)',
        'BoxShadowRowTables' => 'Table rows shadow (color)',
        'BgBorderBottomHeadTables' => 'Table header bottom border (color)',
    ];

    // Contextual menu (μενού χρήστη / dropdown ενεργειών)
    const style_types_contextual_menu = [
        'bgContextualMenu' => 'Dropdown menu background (color)',
        'bgBorderContextualMenu' => 'Dropdown menu border (color)',
        'bgColorListMenu' => 'Dropdown items background (color)',
        'clBorderBottomListMenu' => 'Dropdown items bottom border (color)',
        'clListMenu' => 'Dropdown items text (color)',
        'bgHoveredListMenu' => 'Dropdown items hover background (color)',
        'clHoveredListMenu' => 'Dropdown items hover text (color)',
        'clListMenuUsername' => 'User menu username (color)',
        'clListMenuLogout' => 'User menu logout item (color)',
        'clListMenuDeletion' => 'Dropdown delete item (color)',
    ];

    // Menu popover
    const style_types_menu_popover = [
        'BgMenuPopover' => 'Popover menu background (color)',
        'BgBorderMenuPopover' => 'Popover menu border (color)',
        'BgMenuPopoverOption' => 'Popover options background (color)',
        'clMenuPopoverOption' => 'Popover options text (color)',
        'clBorderBottomMenuPopoverOption' => 'Popover options bottom border (color)',
        'BgHoveredMenuPopoverOption' => 'Popover options hover background (color)',
        'clHoveredMenuPopoverOption' => 'Popover options hover text (color)',
        'clDeleteMenuPopoverOption' => 'Popover delete option (color)',
    ];

    // Ημερολόγιο (Agenda / Calendar)
    const style_types_agenda = [
        'bgAgenda' => 'Calendar background (color)',
        'BgColorHeaderAgenda' => 'Calendar header background (color)',
        'clColorHeaderAgenda' => 'Calendar header text (color)',
        'clColorBodyAgenda' => 'Calendar days/hours text (color)',
        'BgBorderColorAgenda' => 'Calendar border (color)',
        'BgBorderColorAgendaEvent' => 'Calendar event slots border (color)',
        'bgColorHoveredBodyAgenda' => 'Calendar day hover background (color)',
        'clColorHoveredBodyAgenda' => 'Calendar day hover text (color)',
        'bgColorActiveDateTime' => 'Selected/today date background (color)',
        'TextColorActiveDateTime' => 'Selected/today date text (color)',
        'bgColorDeactiveDateTime' => 'Other-month days background (color)',
        'bgPanelEvents' => 'Day events panel background (color)',
    ];

    // Scrollbar
    const style_types_scrollbar = [
        'BgScrollBar' => 'Scrollbar track (color)',
        'BgColorScrollBar' => 'Scrollbar thumb (color)',
        'BgHoveredColorScrollBar' => 'Scrollbar thumb on hover (color)',
    ];

    // Ετικέτες (Badges)
    const style_types_badges = [
        'BgBadgeSuccess' => 'Success badge background (color)',
        'clBadgeSuccess' => 'Success badge text (color)',
        'BgBadgeWarning' => 'Warning badge background (color)',
        'clBadgeWarning' => 'Warning badge text (color)',
        'BgBadgeNeutral' => 'Neutral badge background (color)',
        'clBadgeNeutral' => 'Neutral badge text (color)',
        'BgBadgePrimary' => 'Primary badge background (color)',
        'clBadgePrimary' => 'Primary badge text (color)',
        'BgBadgeAccent' => 'Accent badge background (color)',
        'clBadgeAccent' => 'Accent badge text (color)',
    ];

    // Μπάρα προόδου (Progress bar)
    const style_types_progress_bar = [
        'BackProgressBar' => 'Circular progress inner background (color)',
        'BgProgressBar' => 'Progress bar unfilled part (color)',
        'BgColorProgressBarAndText' => 'Progress bar filled part, percentage (color)',
    ];

    // Tooltips
    const style_types_tooltips = [
        'bgColorTooltip' => 'Tooltips background (color)',
        'TextColorTooltip' => 'Tooltips text (color)',
    ];

    // Όλα τα κλειδιά μαζί (κλειδί => περιγραφή)
    const style_types = self::style_types_general
        + self::style_types_typography
        + self::style_types_links
        + self::style_types_header
        + self::style_types_footer
        + self::style_types_homepage
        + self::style_types_login
        + self::style_types_portfolio
        + self::style_types_course
        + self::style_types_buttons
        + self::style_types_alerts
        + self::style_types_tabs
        + self::style_types_accordions
        + self::style_types_list_group
        + self::style_types_cards
        + self::style_types_forms
        + self::style_types_radios
        + self::style_types_checkboxes
        + self::style_types_inputs
        + self::style_types_select
        + self::style_types_text_editor
        + self::style_types_modals
        + self::style_types_tables
        + self::style_types_contextual_menu
        + self::style_types_menu_popover
        + self::style_types_agenda
        + self::style_types_scrollbar
        + self::style_types_badges
        + self::style_types_progress_bar
        + self::style_types_tooltips;


    private function buildInstructions(): string {
        return "You are a theme designer for an LMS (Learning Management System). " .
               "Create a complete, consistent and visually appealing color theme based on the user's title, notes and color palette. " .
               "If no instructions are given, propose a complete theme yourself. " .
               "You will receive a numbered list of UI elements. " .
               "Assign a color to every number as a 6-digit hex value, e.g. #1a2b3c. " .
               "Ensure sufficient contrast between text and background colors for readability (WCAG AA) including selected checkboxes,radios texts. " .
               "Always respond with a valid, minified JSON object (no spaces, no line breaks).";
    }

    private function buildPrompt(array $keys, string $title, string $description, string $colorPalette, array $logoColors = []): string {
        // Numbered elements instead of key names: the response is about 3 times shorter (see mapIndexedColors())
        $keyLines = [];
        $index = 1;
        foreach ($keys as $key => $keyDescription) {
            $keyDescription = preg_replace('/\s*\((color|image|toggle|number|option)\)$/', '', $keyDescription);
            $keyLines[] = $index++ . ": $keyDescription";
        }
        $prompt = "UI elements (number: element):\n" . implode("\n", $keyLines) . "\n\n";

        if ($title !== '') {
            $prompt .= "Theme title: \"$title\"\n";
        }
        if ($description !== '') {
            $prompt .= "Theme notes:\n$description\n";
        }
        if ($logoColors) {
            $prompt .= "Brand colors from the platform logo (most used first): " . implode(', ', $logoColors) .
                       ". Build the theme around these colors: use them for the primary, accent and header colors, and derive matching backgrounds, texts and states from them.\n";
        }
        if ($colorPalette !== '') {
            $prompt .= "Color palette to follow: $colorPalette\n";
        } elseif (!$logoColors) {
            $prompt .= "Choose an attractive, harmonious color palette that matches the title and notes.\n";
        }

        $rules = [
            'Return every number listed above with its hex color.',
            'Respond only with a minified JSON object of number: color pairs, e.g. {"1":"#ffffff","2":"#1a2b3c"}.',
        ];

        return $prompt . "\nRules:\n- " . implode("\n- ", $rules) . "\n\n";
    }

    public function generateTheme(string $title, string $description, string $colorPalette, array $logoColors = []) {
        global $langAINotAvailable, $langAINotEnabledCourse;

        if (!$this->canUserUseAI()) {
            throw new Exception($langAINotAvailable);
        }
        $provider = $this->getModuleProvider(AI_MODULE_THEME_CREATOR);
        if (!$provider) {
            throw new Exception($langAINotEnabledCourse);
        }

        $keys = array_diff_key(self::colorStyleTypes(), self::linked_color_keys, self::contrast_color_keys, self::always_enabled_styles);

        $data = $provider->completeJSON($this->buildInstructions(), $this->buildPrompt($keys, $title, $description, $colorPalette, $logoColors));

        $styles = self::filterColorStyles(self::mapIndexedColors($data, $keys));
        foreach (self::linked_color_keys as $key => $sourceKey) {
            if (isset($styles[$sourceKey])) {
                $styles[$key] = $styles[$sourceKey];
            }
        }
        foreach (self::contrast_color_keys as $key => $backgroundKey) {
            if (isset($styles[$backgroundKey])) {
                $contrast = self::contrastColor($styles[$backgroundKey], $styles);
                if ($contrast !== null) {
                    $styles[$key] = $contrast;
                }
            }
        }
        foreach (self::text_contrast_keys as $key => $backgroundKeys) {
            $backgrounds = array_values(array_intersect_key($styles, array_flip($backgroundKeys)));
            if ($backgrounds) {
                $preferred = isset($styles[$key]) ? [$styles[$key]] : [];
                $contrast = self::contrastColor($backgrounds, $styles, self::min_text_contrast, $preferred);
                if ($contrast !== null) {
                    $styles[$key] = $contrast;
                }
            }
        }

        $styles = self::always_enabled_styles + $styles;

        $this->generatedSvgs = $this->generateSvgImages($provider, $title, $description, $styles);

        foreach (self::svg_text_overlays as $imageKey => $textKey) {
            if (!isset($this->generatedSvgs[$imageKey])) {
                continue;
            }
            $imageColors = self::svgColors($this->generatedSvgs[$imageKey]);
            if ($imageColors) {
                $preferred = isset($styles[$textKey]) ? [$styles[$textKey]] : [];
                $contrast = self::contrastColor($imageColors, $styles, self::min_text_contrast, $preferred);
                if ($contrast !== null) {
                    $styles[$textKey] = $contrast;
                }
            }
        }

        foreach (self::svg_image_copies as $key => $sourceKey) {
            if (isset($this->generatedSvgs[$sourceKey])) {
                $this->generatedSvgs[$key] = $this->generatedSvgs[$sourceKey];
            }
        }

        $this->generatedSvgs += self::recolorLogo($styles);

        // The jumbotron gradient is drawn over loginImg: make it transparent so the SVG stays visible
        if (isset($this->generatedSvgs['loginImg'])) {
            $styles['loginJumbotronBgColor'] = 'rgba(0, 0, 0, 0)';
            $styles['loginJumbotronRadialBgColor'] = 'rgba(0, 0, 0, 0)';
        }

        return $styles;
    }

    // Κλειδιά λογότυπου
    const logo_image_keys = ['imageUpload', 'imageUploadSmall'];

    // Τα αρχικά χρώματα του λογότυπου eclass
    const logo_color_map = [
        '#0073E6' => ['buttonBgColor', 'linkColor'],
        '#2B3944' => ['linkColorHeader', 'ColorHyperTexts'],
    ];

    private static function recolorLogo(array $styles): array {
        $logo = @file_get_contents(dirname(__DIR__, 4) . '/resources/img/eclass-new-logo.svg');
        if ($logo === false) {
            return [];
        }
        // Ποτέ το λογότυπο να μην έχει χρώματα του header
        $headerBg = $styles['BgColorWrapperHeader'] ?? null;
        $headerLuminance = $headerBg !== null ? self::colorLuminance($headerBg) : null;

        foreach (self::logo_color_map as $originalColor => $themeKeys) {
            $newColor = null;
            foreach ($themeKeys as $themeKey) {
                if (empty($styles[$themeKey])) {
                    continue;
                }
                if ($headerLuminance !== null) {
                    $luminance = self::colorLuminance($styles[$themeKey]);
                    if ($luminance === null) {
                        continue;
                    }
                    $ratio = (max($luminance, $headerLuminance) + 0.05) / (min($luminance, $headerLuminance) + 0.05);
                    if ($ratio < self::min_icon_contrast) {
                        continue;
                    }
                }
                $newColor = $styles[$themeKey];
                break;
            }
            // No suitable theme key: a color that contrasts with the header background
            if ($newColor === null && $headerBg !== null) {
                $newColor = self::contrastColor($headerBg, $styles);
            }
            if ($newColor !== null) {
                $logo = str_ireplace('"' . $originalColor . '"', '"' . $newColor . '"', $logo);
            }
        }
        $logo = self::sanitizeSvg($logo);
        if ($logo === null) {
            return [];
        }
        return array_fill_keys(self::logo_image_keys, $logo);
    }

    // Κλειδιά που παίρνουν χρώμα άλλον κλειδιών
    const linked_color_keys = [
        'ClActiveCheckboxes' => 'ColorHyperTexts',
    ];

    // Αντίθεση στα icons των ckecked checkboxes
    const contrast_color_keys = [
        'ClIconCheckboxes' => 'BgActiveCheckboxes',     // check icon on the checked checkbox
    ];

    // WCAG 2.1 contrast
    const min_icon_contrast = 3.0;

    // WCAG 2.1 minimum contrast for normal text (1.4.3 Contrast, level AA)
    const min_text_contrast = 4.5;

    // Text color keys that must contrast with all of their background keys (key => background keys);
    // the AI still proposes them and its color is kept when it already has enough contrast
    const text_contrast_keys = [
        'loginTextColor' => ['loginTextBgColor', 'loginTextBgColorSmallScreen'],   // jumbotron intro text
    ];

    private static function contrastColor($backgrounds, array $styles, float $minRatio = self::min_icon_contrast, array $preferred = []): ?string {
        $bgLuminances = [];
        foreach ((array) $backgrounds as $background) {
            $luminance = self::colorLuminance($background);
            if ($luminance !== null) {
                $bgLuminances[] = $luminance;
            }
        }
        if (!$bgLuminances) {
            return null;
        }
        $themeCandidates = array_filter(array_merge($preferred, [$styles['ColorHyperTexts'] ?? null, $styles['bgColor'] ?? null]));
        $fallbackCandidates = ['rgba(255, 255, 255, 1)', 'rgba(0, 0, 0, 1)'];

        // A candidate's contrast is its lowest ratio over all backgrounds
        $pick = function (array $candidates, float $minRatio) use ($bgLuminances): ?string {
            $best = null;
            $bestRatio = $minRatio;
            foreach ($candidates as $candidate) {
                $luminance = self::colorLuminance($candidate);
                if ($luminance === null) {
                    continue;
                }
                $ratio = INF;
                foreach ($bgLuminances as $bgLuminance) {
                    $ratio = min($ratio, (max($luminance, $bgLuminance) + 0.05) / (min($luminance, $bgLuminance) + 0.05));
                }
                if ($ratio >= $bestRatio) {
                    $best = $candidate;
                    $bestRatio = $ratio;
                }
            }
            return $best;
        };

        // Preferred colors win as soon as they are good enough (keeps the AI's choice when possible)
        foreach ($preferred as $color) {
            if ($pick([$color], $minRatio) !== null) {
                return $color;
            }
        }
        return $pick($themeCandidates, $minRatio) ?? $pick($fallbackCandidates, 0);
    }

    private static function colorLuminance(string $color): ?float {
        $color = trim($color);
        if (preg_match('/^#([0-9a-f]{3,8})$/i', $color, $m)) {
            $hex = $m[1];
            if (strlen($hex) <= 4) {
                $hex = preg_replace('/(.)/', '$1$1', $hex);
            }
            $rgb = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
            $alpha = strlen($hex) === 8 ? hexdec(substr($hex, 6, 2)) / 255 : 1;
        } elseif (preg_match('/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*([\d.]+)\s*)?\)$/i', $color, $m)) {
            $rgb = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $alpha = isset($m[4]) && $m[4] !== '' ? (float) $m[4] : 1;
        } else {
            return null;
        }
        $alpha = max(0, min(1, $alpha));
        $channels = [];
        foreach ($rgb as $value) {
            $value = (min(255, $value) * $alpha + 255 * (1 - $alpha)) / 255;
            $channels[] = $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }
        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    // Κλειδιά για svg images
    const svg_image_types = [
        'loginImg' => 'Homepage jumbotron background, wide landscape, viewBox 0 0 1920 600',
        'loginBgImage' => 'Login page full-screen background, viewBox 0 0 1920 1080',
        'imageUploadForm' => 'Illustration beside platform creation forms, portrait, viewBox 0 0 600 800',
        'imageUploadBriefProfilePortfolio' => 'Portfolio profile panel background like a card panel, wide banner, viewBox 0 0 1200 300. Generate light mode svg'
    ];

    // svg σε ίδια κλειδιά
    const svg_image_copies = [
        'imageUploadRegistration' => 'imageUploadForm',   // registration form image = creation form image
    ];


    const svg_text_overlays = [
        'imageUploadBriefProfilePortfolio' => 'BriefProfilePortfolioTextColor',   // portfolio profile texts
    ];

    /**
     * @brief The colors used in an SVG (fill, stop-color, style fill/stop-color), as hex / rgb(a)
     * @param string $svg sanitized SVG markup
     * @return array distinct colors that colorLuminance() can read
     */
    private static function svgColors(string $svg): array {
        preg_match_all('/(?:fill|stop-color)\s*[=:]\s*["\']?\s*(#[0-9a-fA-F]{3,8}|rgba?\([^)]*\))/i', $svg, $matches);
        $colors = [];
        foreach (array_unique($matches[1]) as $color) {
            if (self::colorLuminance($color) !== null) {
                $colors[] = $color;
            }
        }
        return $colors;
    }

    // Max size SVG
    const svg_max_bytes = 100000;

    // SVG elements kept by sanitizeSvg() (via AIThemeSvgAllowedTags); everything else (script, style,
    // foreignObject, image, a, text, ...) is removed, stricter than the enshrined/svg-sanitize default list
    const svg_allowed_elements = ['svg', 'g', 'defs', 'title', 'desc', 'path', 'rect', 'circle', 'ellipse',
        'line', 'polyline', 'polygon', 'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask',
        'pattern', 'use', 'symbol'];

    /** @var array key => sanitized SVG markup, filled by generateTheme() */
    private $generatedSvgs = [];

    /**
     * @brief SVG images generated by the last generateTheme() call
     * @return array key => sanitized SVG markup
     */
    public function getGeneratedSvgs(): array {
        return $this->generatedSvgs;
    }

    private function buildSvgInstructions(): string {
        return "You are an illustrator creating decorative SVG images for an LMS theme. " .
               "Create abstract, modern, lightweight vector artwork (shapes, waves, gradients, subtle patterns). " .
               "No text, no external references, no scripts, no <style>, no <image>, no <foreignObject>. " .
               "Each SVG must be a single <svg> element with xmlns=\"http://www.w3.org/2000/svg\", the given viewBox and preserveAspectRatio=\"xMidYMid slice\". " .
               "Keep each SVG under 6000 characters. " .
               "Always respond with a valid JSON object.";
    }

    private function buildSvgPrompt(string $title, string $description, array $styles): string {
        $prompt = "Images (key: purpose):\n";
        foreach (self::svg_image_types as $key => $purpose) {
            $prompt .= "$key: $purpose";
            // Κείμενο τοποθετημένο πάνω στην εικόνα: το ai ενημερώνεται, ώστε το κείμενο στην εικόνα να παραμείνει ευανάγνωστο.
            $textKey = self::svg_text_overlays[$key] ?? null;
            if ($textKey !== null && isset($styles[$textKey])) {
                $prompt .= ". Profile text in $styles[$textKey] is placed over this SVG, so draw the artwork only with colors that have at least 4.5:1 contrast against $styles[$textKey] (the value is still full SVG markup, not a color)";
            }
            $prompt .= "\n";
        }

        $paletteKeys = ['bgColor', 'BgColorWrapperHeader', 'buttonBgColor', 'linkColor',
            'loginJumbotronBgColor', 'loginJumbotronRadialBgColor', 'BgColorCardLogin', 'BgForms'];
        $palette = [];
        foreach ($paletteKeys as $key) {
            if (isset($styles[$key])) {
                $palette[] = $styles[$key];
            }
        }
        $palette = array_unique($palette);
        if ($palette) {
            $prompt .= "\nUse these theme colors: " . implode(', ', $palette) . "\n";
        }
        if ($title !== '') {
            $prompt .= "Theme title: \"$title\"\n";
        }
        if ($description !== '') {
            $prompt .= "Theme notes:\n$description\n";
        }

        $rules = [
            'Return every key listed above with its SVG markup as a string value.',
            'Respond only with a JSON object of key: value pairs.',
        ];

        return $prompt . "\nRules:\n- " . implode("\n- ", $rules) . "\n\n";
    }

    private function generateSvgImages(AIProviderInterface $provider, string $title, string $description, array $styles): array {
        try {
            $data = $provider->completeJSON($this->buildSvgInstructions(), $this->buildSvgPrompt($title, $description, $styles));
        } catch (Exception $e) {
            error_log("AI theme creator SVG error: " . $e->getMessage());
            return [];
        }

        $svgs = [];
        foreach (self::svg_image_types as $key => $purpose) {
            if (!isset($data[$key]) || !is_string($data[$key])) {
                error_log("AI theme creator SVG: no SVG returned for $key");
                continue;
            }
            $svg = self::sanitizeSvg($data[$key]);
            if ($svg === null) {
                // Log the start of what came back (e.g. a color instead of SVG markup), never the whole response
                error_log("AI theme creator SVG: rejected value for $key: " . mb_substr(preg_replace('/\s+/', ' ', $data[$key]), 0, 120));
                continue;
            }
            $svgs[$key] = $svg;
        }
        return $svgs;
    }

    private static function sanitizeSvg(string $svg): ?string {
        // Remove possible markdown code fences
        $svg = trim(preg_replace('/^```(?:svg|xml)?\s*|\s*```$/i', '', trim($svg)));
        if ($svg === '' || strlen($svg) > self::svg_max_bytes) {
            return null;
        }
        // Browsers render an SVG image only with the SVG namespace
        $svg = preg_replace('/<svg\b(?![^>]*\bxmlns\s*=)/', '<svg xmlns="http://www.w3.org/2000/svg"', $svg, 1);

        $sanitizer = new \enshrined\svgSanitize\Sanitizer();
        $sanitizer->setAllowedTags(new AIThemeSvgAllowedTags());
        $sanitizer->removeRemoteReferences(true);
        $sanitizer->removeXMLTag(true);
        $clean = $sanitizer->sanitize($svg);
        if (!is_string($clean) || trim($clean) === '') {
            return null;
        }

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($clean, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || !$dom->documentElement
            || $dom->documentElement->localName !== 'svg'
            || $dom->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg') {
            return null;
        }

        
        $removed = false;
        foreach (iterator_to_array((new DOMXPath($dom))->query('//@*')) as $attr) {
            if (preg_match('/url\s*\(\s*[\'"]?\s*data:/i', $attr->value)) {
                $attr->ownerElement->removeAttributeNode($attr);
                $removed = true;
            }
        }

        return $removed ? $dom->saveXML($dom->documentElement) : trim($clean);
    }

    public static function storeSvgImages(string $themeDir, array $svgs): array {
        $files = [];
        foreach ($svgs as $key => $svg) {
            // Only known keys and markup that is still safe after the session round trip
            if ((!isset(self::svg_image_types[$key]) && !isset(self::svg_image_copies[$key]) && !in_array($key, self::logo_image_keys, true)) || !is_string($svg)) {
                continue;
            }
            $svg = self::sanitizeSvg($svg);
            if ($svg === null) {
                continue;
            }
            $fileName = "ai-$key.svg";
            if (file_put_contents("$themeDir/$fileName", $svg) !== false) {
                $files[$key] = $fileName;
            }
        }
        return $files;
    }

    const always_enabled_styles = [
        'enable_aside_main_cards' => '1',
        'enable_aside_main_cards_no_border_radius' => '1',
        'AddPaddingFormWrapper' => '1',
        'MaxHeightMaxScreenJumbotron' => '1',
        'PositionJumbotronText' => '1',
        'AddPaddingListGroup' => '1',
        'AddPaddingAnnouncementsListGroup' => '1',
        'maxWidthTextJumbotron' => '550',
        'FormLoginPlacement' => 'center-position',
        'openeclassBanner' => '1',
        'bgColorContainerPortfolioInfo' => 'rgba(255, 0, 0, 0)',
        'BgColorWrapperPortfolioCourses' => 'rgba(255, 0, 0, 0)',
        'FormsBoxShadow' => 'rgba(0, 0, 0, 0)',
        'BoxShadowRowTables' => 'rgba(0, 0, 0, 0)',
        'BgColorAnnouncementHomepageLink' => 'rgba(0, 0, 0, 0)',
        'bgColorSectionPortfolioBtns' => 'rgba(255, 0, 0, 0)',
        'BriefProfilePortfolioBgColor' => 'rgba(255, 0, 0, 0)',
        'BriefProfilePortfolioBgColor_gr' => 'rgba(255, 0, 0, 0)',
        'widthOfForm' => '1',
        'sliderWidthImgForm' => '75',
        'strechedImgOfForm' => '1',
        'TypeImageForm' => 'repeated'
    ];

    private static function colorStyleTypes(): array {
        return array_filter(self::style_types, function ($description) {
            return str_ends_with($description, '(color)');
        });
    }

    private static function mapIndexedColors(array $data, array $keys): array {
        $mapped = [];
        $index = 1;
        foreach (array_keys($keys) as $key) {
            if (isset($data[$index])) {
                $mapped[$key] = $data[$index];
            } elseif (isset($data[(string) $index])) {
                $mapped[$key] = $data[(string) $index];
            }
            $index++;
        }
        return $mapped;
    }

    private static function filterColorStyles(array $data): array {
        $colorPattern = '/^(#([0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\))$/';
        $colorKeys = self::colorStyleTypes();
        $styles = [];
        foreach ($data as $key => $value) {
            if (!is_string($key) || !is_string($value) || !isset($colorKeys[$key])) {
                continue;
            }
            $value = trim($value);
            if (preg_match($colorPattern, $value)) {
                $styles[$key] = $value;
            }
        }
        return $styles;
    }

    private static function languageName(string $code): string {
        $names = ['el' => 'Greek', 'en' => 'English', 'de' => 'German', 'fr' => 'French', 'es' => 'Spanish', 'it' => 'Italian'];
        return $names[$code] ?? 'English';
    }
 

}

/**
 * @brief Element whitelist for enshrined/svg-sanitize in AIThemeCreatorService::sanitizeSvg():
 * only the shape / gradient elements of AIThemeCreatorService::svg_allowed_elements
 */
class AIThemeSvgAllowedTags implements \enshrined\svgSanitize\data\TagInterface {
    public static function getTags() {
        return AIThemeCreatorService::svg_allowed_elements;
    }
}
