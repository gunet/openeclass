<?php

require_once __DIR__ . '/AIService.php';

class AIThemeCreatorService extends AIService {

    /*
     * Τα κλειδιά του $theme_options_styles (βλ. theme_initialization() στο include/lib/theme.php),
     * ομαδοποιημένα ανά κατηγορία, με περιγραφή στα ελληνικά.
     * Στο τέλος κάθε περιγραφής δηλώνεται ο τύπος τιμής:
     *   (χρώμα)        : CSS χρώμα, π.χ. #ffffff ή rgba(255,255,255,1)
     *   (εικόνα)       : όνομα αρχείου εικόνας στο courses/theme_data/{theme_id}/
     *   (ενεργοποίηση) : αν οριστεί (οποιαδήποτε τιμή) ενεργοποιείται η λειτουργία
     *   (αριθμός)      : ακέραια τιμή
     *   (επιλογή)      : μία από τις αναφερόμενες τιμές
     */

    // Γενική εμφάνιση πλατφόρμας (body, διάταξη, κύριο περιεχόμενο)
    const style_types_general = [
        'bgColor' => 'Χρώμα φόντου (background) ολόκληρης της πλατφόρμας (body). Όταν υπάρχει bgImage, χρησιμοποιείται και ως χρώμα του overlay πάνω στην εικόνα (χρώμα)',
        'bgImage' => 'Εικόνα φόντου του body της πλατφόρμας, στη θέση του απλού χρώματος bgColor (εικόνα)',
        'bgType' => 'Τρόπος εμφάνισης της εικόνας φόντου bgImage: "stretch" (τέντωμα 100%), "fix" (τέντωμα και σταθερή κατά το scroll), αλλιώς προεπιλεγμένη συμπεριφορά (επανάληψη) (επιλογή)',
        'bgOpacityImage' => 'Εφαρμογή φίλτρου (overlay) στην εικόνα φόντου bgImage με το χρώμα της επιλογής bgColor (ενεργοποίηση)',
        'faviconUpload' => 'Εικονίδιο (favicon) της πλατφόρμας στην καρτέλα του browser (εικόνα)',
        'view_platform' => 'Τύπος προβολής της πλατφόρμας: "boxed" (περιεχόμενο σε κεντραρισμένο κουτί σταθερού πλάτους) ή "fluid" (πλήρες πλάτος) (επιλογή)',
        'fluidContainerWidth' => 'Μέγιστο πλάτος (σε px) του περιεχομένου της πλατφόρμας, προεπιλογή 1140 (αριθμός)',
        'bgColorContentPlatform' => 'Χρώμα φόντου της κύριας περιοχής περιεχομένου (module-container) των σελίδων (χρώμα)',
        'EnableBorderSidesOfMain' => 'Εμφάνιση περιγράμματος στις πλάγιες πλευρές (αριστερά-δεξιά) του κύριου περιεχομένου, header, footer και ενοτήτων αρχικής σελίδας (ενεργοποίηση)',
        'borderColorContentPlatformLeftRight' => 'Χρώμα του πλάγιου περιγράμματος (αριστερά-δεξιά) του κύριου περιεχομένου, όταν είναι ενεργό το EnableBorderSidesOfMain (χρώμα)',
        'enable_aside_main_cards' => 'Προβολή της πλατφόρμας σε στυλ καρτών: το αριστερό μενού και το κύριο περιεχόμενο εμφανίζονται ως ξεχωριστές κάρτες με περίγραμμα (ενεργοποίηση)',
        'enable_aside_main_cards_no_border_radius' => 'Προβολή σε στυλ καρτών με μικρή στρογγυλοποίηση γωνιών (4px) στα κύρια containers (ενεργοποίηση)',
        'bgColorSectionContainers' => 'Χρώμα φόντου των κύριων containers των ενοτήτων (main-container) στην προβολή καρτών (χρώμα)',
        'bgBorderColorSectionContainers' => 'Χρώμα περιγράμματος των κύριων containers των ενοτήτων στην προβολή καρτών (χρώμα)',
        'bgColorBreadcrumb' => 'Χρώμα φόντου του breadcrumb (διαδρομή πλοήγησης) (χρώμα)',
        'BorderColorBreadcrumb' => 'Χρώμα περιγράμματος του breadcrumb (διαδρομή πλοήγησης) (χρώμα)',
        'openeclassBanner' => 'Απόκρυψη του banner του Open eClass (ενεργοποίηση)',
        'BgColorLinkBanner' => 'Χρώμα φόντου του συνδέσμου (link) μέσα στο banner (χρώμα)',
        'contactUpload' => 'Εικόνα φόντου της σελίδας επικοινωνίας (εικόνα)',
    ];

    // Τυπογραφία - χρώματα κειμένων
    const style_types_typography = [
        'ColorHyperTexts' => 'Βασικό χρώμα κειμένων της πλατφόρμας (p, strong, li, small, τίτλοι h1-h6, labels κ.λπ.) (χρώμα)',
        'ColorMutedTexts' => 'Χρώμα δευτερευόντων / αχνών κειμένων (text-muted, βοηθητικές ετικέτες) (χρώμα)',
        'ColorRedText' => 'Χρώμα κόκκινων κειμένων (text-danger), π.χ. μηνύματα σφάλματος (χρώμα)',
        'ColorGreenText' => 'Χρώμα πράσινων κειμένων (text-success), π.χ. μηνύματα επιτυχίας (χρώμα)',
        'ColorBlueText' => 'Χρώμα μπλε κειμένων (text-primary / text-info) (χρώμα)',
        'ColorOrangeText' => 'Χρώμα πορτοκαλί κειμένων (text-warning) (χρώμα)',
    ];

    // Σύνδεσμοι (links) πλατφόρμας
    const style_types_links = [
        'linkColor' => 'Βασικό χρώμα των συνδέσμων (links) της πλατφόρμας (χρώμα)',
        'linkHoverColor' => 'Χρώμα των συνδέσμων της πλατφόρμας κατά το hover (χρώμα)',
        'linkDeleteColor' => 'Χρώμα των συνδέσμων διαγραφής (link-delete) (χρώμα)',
    ];

    // Header (κεφαλίδα)
    const style_types_header = [
        'BgColorWrapperHeader' => 'Χρώμα φόντου του header (κεφαλίδας) της πλατφόρμας (χρώμα)',
        'linkColorHeader' => 'Χρώμα των συνδέσμων και εικονιδίων του header (χρώμα)',
        'linkHoverColorHeader' => 'Χρώμα των συνδέσμων του header κατά το hover (χρώμα)',
        'linkActiveBgColorHeader' => 'Χρώμα φόντου του ενεργού (επιλεγμένου) συνδέσμου στο header (χρώμα)',
        'linkActiveColorHeader' => 'Χρώμα κειμένου του ενεργού (επιλεγμένου) συνδέσμου στο header (χρώμα)',
        'HoveredActiveLinkColorHeader' => 'Χρώμα του ενεργού συνδέσμου του header κατά το hover (χρώμα)',
        'shadowHeader' => 'Αφαίρεση της σκιάς στο κάτω μέρος του header (ενεργοποίηση)',
        'enableBoxLogo' => 'Εμφάνιση του λογότυπου μέσα σε κουτί (box) με δικό του φόντο (ενεργοποίηση)',
        'BgColorContainerLogo' => 'Χρώμα φόντου του κουτιού του λογότυπου στο header (χρώμα)',
        'imageUpload' => 'Λογότυπο της πλατφόρμας για μεγάλες οθόνες (εικόνα)',
        'imageUploadSmall' => 'Λογότυπο της πλατφόρμας για μικρές οθόνες (εικόνα)',
    ];

    // Footer (υποσέλιδο)
    const style_types_footer = [
        'bgColorWrapperFooter' => 'Χρώμα φόντου του footer (υποσέλιδου) της πλατφόρμας (χρώμα)',
        'linkColorFooter' => 'Χρώμα των συνδέσμων του footer (χρώμα)',
        'linkHoverColorFooter' => 'Χρώμα των συνδέσμων του footer κατά το hover (χρώμα)',
        'linkCopyrightColorFooter' => 'Χρώμα του συνδέσμου / κειμένου copyright στο footer (χρώμα)',
        'linkCopyrightHoverColorFooter' => 'Χρώμα του συνδέσμου copyright στο footer κατά το hover (χρώμα)',
        'imageUploadFooter' => 'Εικόνα / λογότυπο που εμφανίζεται στο footer (εικόνα)',
    ];

    // Αρχική σελίδα (jumbotron, κείμενο εισαγωγής, ανακοινώσεις, στατιστικά, δημοφιλή μαθήματα)
    const style_types_homepage = [
        'loginJumbotronBgColor' => 'Βασικό χρώμα φόντου του jumbotron (banner) της αρχικής σελίδας, χρησιμοποιείται σε radial gradient μαζί με το loginJumbotronRadialBgColor (χρώμα)',
        'loginJumbotronRadialBgColor' => 'Δεύτερο (κεντρικό) χρώμα του radial gradient στο φόντο του jumbotron της αρχικής σελίδας (χρώμα)',
        'loginImg' => 'Εικόνα φόντου του jumbotron της αρχικής σελίδας (εικόνα)',
        'JumbotronWithVideo' => 'Χρήση βίντεο στη θέση της εικόνας φόντου του jumbotron της αρχικής σελίδας (ενεργοποίηση)',
        'maxHeightJumbotron' => 'Ύψος (σε px) του jumbotron της αρχικής σελίδας (αριθμός)',
        'MaxHeightMaxScreenJumbotron' => 'Το jumbotron της αρχικής σελίδας καλύπτει όλο το ύψος της οθόνης (ενεργοποίηση)',
        'MaxHeightHalfMaxScreenJumbotron' => 'Το jumbotron της αρχικής σελίδας καλύπτει το μισό ύψος της οθόνης (ενεργοποίηση)',
        'loginTextColor' => 'Χρώμα του κειμένου εισαγωγής (τίτλος και κείμενο) μέσα στο jumbotron της αρχικής σελίδας (χρώμα)',
        'loginTextBgColor' => 'Χρώμα φόντου του κουτιού του κειμένου εισαγωγής στο jumbotron (μεγάλες οθόνες) (χρώμα)',
        'loginTextBgColorSmallScreen' => 'Χρώμα φόντου του κουτιού του κειμένου εισαγωγής στο jumbotron για μικρές οθόνες (χρώμα)',
        'maxWidthTextJumbotron' => 'Μέγιστο πλάτος (σε px) του κουτιού του κειμένου εισαγωγής στο jumbotron (αριθμός)',
        'PositionJumbotronText' => 'Κάθετη θέση του κειμένου εισαγωγής μέσα στο jumbotron: 0 = πάνω, 1 = κέντρο, 2 = κάτω (επιλογή)',
        'introTextCenterPos' => 'Κεντράρισμα του τίτλου και στοίχιση (justify) του κειμένου εισαγωγής στο jumbotron (ενεργοποίηση)',
        'BgColorAnnouncementHomepage' => 'Πρώτο χρώμα του linear gradient στο φόντο της ενότητας ανακοινώσεων της αρχικής σελίδας (χρώμα)',
        'BgColorAnnouncementHomepage_gr' => 'Δεύτερο χρώμα του linear gradient στο φόντο της ενότητας ανακοινώσεων της αρχικής σελίδας (χρώμα)',
        'BgColorAnnouncementHomepageLink' => 'Χρώμα φόντου κάθε στοιχείου της λίστας ανακοινώσεων στην αρχική σελίδα (χρώμα)',
        'BgBorderColorAnnouncementHomepageLink' => 'Χρώμα του κάτω περιγράμματος κάθε στοιχείου της λίστας ανακοινώσεων στην αρχική σελίδα (χρώμα)',
        'clColorAnnouncementHomepageLinkElement' => 'Χρώμα των συνδέσμων (τίτλων) της λίστας ανακοινώσεων στην αρχική σελίδα (χρώμα)',
        'clHoveredColorAnnouncementHomepageLinkElement' => 'Χρώμα των συνδέσμων της λίστας ανακοινώσεων στην αρχική σελίδα κατά το hover (χρώμα)',
        'TextColorAnnouncementHomepage' => 'Χρώμα κειμένων της ενότητας ανακοινώσεων στην αρχική σελίδα (χρώμα)',
        'bgCardAnnouncementDate' => 'Χρώμα φόντου της κάρτας ημερομηνίας των ανακοινώσεων στην αρχική σελίδα (χρώμα)',
        'TextColorCardAnnouncementDate' => 'Χρώμα κειμένου της κάρτας ημερομηνίας των ανακοινώσεων στην αρχική σελίδα (χρώμα)',
        'AddPaddingAnnouncementsListGroup' => 'Προσθήκη εσωτερικού περιθωρίου (padding) αριστερά-δεξιά στη λίστα ανακοινώσεων της αρχικής σελίδας (ενεργοποίηση)',
        'BgColorStatisticsHomepage' => 'Πρώτο χρώμα του linear gradient στο φόντο της ενότητας στατιστικών της αρχικής σελίδας (χρώμα)',
        'BgColorStatisticsHomepage_gr' => 'Δεύτερο χρώμα του linear gradient στο φόντο της ενότητας στατιστικών της αρχικής σελίδας (χρώμα)',
        'TextColorStatisticsHomepage' => 'Χρώμα κειμένων της ενότητας στατιστικών της αρχικής σελίδας (χρώμα)',
        'BgColorPopularCoursesHomepage' => 'Πρώτο χρώμα του linear gradient στο φόντο της ενότητας δημοφιλών μαθημάτων της αρχικής σελίδας (χρώμα)',
        'BgColorPopularCoursesHomepage_gr' => 'Δεύτερο χρώμα του linear gradient στο φόντο της ενότητας δημοφιλών μαθημάτων της αρχικής σελίδας (χρώμα)',
        'TextColorPopularCoursesHomepage' => 'Χρώμα κειμένων της ενότητας δημοφιλών μαθημάτων της αρχικής σελίδας (χρώμα)',
        'BgColorTextsHomepage' => 'Πρώτο χρώμα του linear gradient στο φόντο της ενότητας κειμένων (texts) της αρχικής σελίδας (χρώμα)',
        'BgColorTextsHomepage_gr' => 'Δεύτερο χρώμα του linear gradient στο φόντο της ενότητας κειμένων (texts) της αρχικής σελίδας (χρώμα)',
        'TextColorTextsHomepage' => 'Χρώμα κειμένων της ενότητας κειμένων (texts) της αρχικής σελίδας (χρώμα)',
    ];

    // Σελίδα σύνδεσης (login)
    const style_types_login = [
        'loginImgL' => 'Εικόνα που εμφανίζεται στη δεξιά πλευρά της σελίδας σύνδεσης (εικόνα)',
        'loginBgImage' => 'Εικόνα φόντου της σελίδας σύνδεσης (εικόνα)',
        'FormLoginPlacement' => 'Θέση της φόρμας σύνδεσης: "center-position" για κεντραρισμένη φόρμα χωρίς πλάγια εικόνα (επιλογή)',
        'BgColorCardLogin' => 'Χρώμα φόντου της κάρτας της φόρμας σύνδεσης (χρώμα)',
        'BgBorderColorCardLogin' => 'Χρώμα περιγράμματος της κάρτας της φόρμας σύνδεσης (χρώμα)',
        'textColorCardLogin' => 'Χρώμα κειμένων (τίτλοι, labels) της φόρμας σύνδεσης (χρώμα)',
        'linkColorCardLogin' => 'Χρώμα των συνδέσμων μέσα στη φόρμα σύνδεσης (π.χ. "Ξέχασα τον κωδικό") (χρώμα)',
        'linkHoverColorCardLogin' => 'Χρώμα των συνδέσμων της φόρμας σύνδεσης κατά το hover (χρώμα)',
        'bgColorLoginButton' => 'Χρώμα φόντου του κουμπιού σύνδεσης (χρώμα)',
        'textColorLoginButton' => 'Χρώμα κειμένου του κουμπιού σύνδεσης (χρώμα)',
        'bgHoverColorLoginButton' => 'Χρώμα φόντου του κουμπιού σύνδεσης κατά το hover (χρώμα)',
    ];

    // Χαρτοφυλάκιο χρήστη (portfolio)
    const style_types_portfolio = [
        'BriefProfilePortfolioBgColor' => 'Πρώτο χρώμα του radial gradient στο φόντο του σύντομου προφίλ χρήστη στο χαρτοφυλάκιο (χρώμα)',
        'BriefProfilePortfolioBgColor_gr' => 'Δεύτερο χρώμα του radial gradient στο φόντο του σύντομου προφίλ χρήστη στο χαρτοφυλάκιο (χρώμα)',
        'imageUploadBriefProfilePortfolio' => 'Εικόνα φόντου του σύντομου προφίλ χρήστη στο χαρτοφυλάκιο (εικόνα)',
        'BriefProfilePortfolioTextColor' => 'Χρώμα κειμένων του σύντομου προφίλ χρήστη στο χαρτοφυλάκιο (χρώμα)',
        'bgColorContainerPortfolioInfo' => 'Χρώμα φόντου του container πληροφοριών του προφίλ στο χαρτοφυλάκιο (χρώμα)',
        'bgColorSectionPortfolioBtns' => 'Χρώμα φόντου της ενότητας κουμπιών κάτω από το προφίλ στο χαρτοφυλάκιο (χρώμα)',
        'bgColorContainerPortfolioButtons' => 'Χρώμα φόντου του container των κουμπιών (Προφίλ, Διαχείριση, Στατιστικά) στο χαρτοφυλάκιο (χρώμα)',
        'bgColorPortfolioButtons' => 'Χρώμα φόντου των κουμπιών (Προφίλ, Διαχείριση, Στατιστικά) στο χαρτοφυλάκιο (χρώμα)',
        'textColorPortfolioButtons' => 'Χρώμα κειμένου / εικονιδίων των κουμπιών στο χαρτοφυλάκιο (χρώμα)',
        'bgHoverColorPortfolioButtons' => 'Χρώμα φόντου των κουμπιών του χαρτοφυλακίου κατά το hover (χρώμα)',
        'BgColorWrapperPortfolioCourses' => 'Χρώμα φόντου της ενότητας μαθημάτων στο χαρτοφυλάκιο (χρώμα)',
    ];

    // Σελίδα μαθήματος (αριστερό μενού, κύρια στήλη, ενότητες)
    const style_types_course = [
        'leftNavBgColor' => 'Χρώμα φόντου του αριστερού μενού εργαλείων του μαθήματος (χρώμα)',
        'leftNavBgColorSmallScreen' => 'Χρώμα φόντου του αριστερού μενού του μαθήματος σε μικρές οθόνες (χρώμα)',
        'leftMenuFontColor' => 'Χρώμα των επικεφαλίδων (κατηγοριών) του αριστερού μενού του μαθήματος (χρώμα)',
        'leftMenuHoverFontColor' => 'Χρώμα των επικεφαλίδων του αριστερού μενού του μαθήματος κατά το hover (χρώμα)',
        'leftSubMenuFontColor' => 'Χρώμα των εργαλείων (υπομενού) του αριστερού μενού του μαθήματος (χρώμα)',
        'leftSubMenuHoverFontColor' => 'Χρώμα των εργαλείων του αριστερού μενού του μαθήματος κατά το hover (χρώμα)',
        'leftSubMenuHoverBgColor' => 'Χρώμα φόντου των εργαλείων του αριστερού μενού του μαθήματος κατά το hover (χρώμα)',
        'leftMenuSelectedBgColor' => 'Χρώμα φόντου του ενεργού (επιλεγμένου) εργαλείου στο αριστερό μενού του μαθήματος (χρώμα)',
        'leftMenuSelectedLinkColor' => 'Χρώμα κειμένου του ενεργού (επιλεγμένου) εργαλείου στο αριστερό μενού του μαθήματος (χρώμα)',
        'RightColumnCourseBgColor' => 'Χρώμα φόντου της κύριας (δεξιάς) στήλης περιεχομένου του μαθήματος (χρώμα)',
        'RightColumnCourseBgImage' => 'Εικόνα φόντου της κύριας (δεξιάς) στήλης περιεχομένου του μαθήματος (εικόνα)',
        'BorderLeftToRightColumnCourseBgColor' => 'Χρώμα περιγράμματος στην αριστερή πλευρά της κύριας στήλης του μαθήματος (διαχωριστικό από το αριστερό μενού) (χρώμα)',
        'AboutChatContainer' => 'Χρώμα φόντου του container της συζήτησης (chat) στην αρχική σελίδα μαθήματος (χρώμα)',
        'AboutBorderChatContainer' => 'Χρώμα περιγράμματος του container της συζήτησης (chat) (χρώμα)',
        'AboutChatContainerBoxShadow' => 'Χρώμα σκιάς (box-shadow) του container της συζήτησης (chat) (χρώμα)',
        'AboutCourseInfoContainer' => 'Χρώμα φόντου του container πληροφοριών μαθήματος (χρώμα)',
        'AboutBorderCourseInfoContainer' => 'Χρώμα περιγράμματος του container πληροφοριών μαθήματος (χρώμα)',
        'AboutCourseInfoContainerBoxShadow' => 'Χρώμα σκιάς (box-shadow) του container πληροφοριών μαθήματος (χρώμα)',
        'AboutUnitsContainer' => 'Χρώμα φόντου του container των θεματικών ενοτήτων του μαθήματος (χρώμα)',
        'AboutBorderUnitsContainer' => 'Χρώμα περιγράμματος του container των θεματικών ενοτήτων του μαθήματος (χρώμα)',
        'AboutUnitsContainerBoxShadow' => 'Χρώμα σκιάς (box-shadow) του container των θεματικών ενοτήτων του μαθήματος (χρώμα)',
        'bgContainerImportantAnnouncement' => 'Χρώμα φόντου του container σημαντικής ανακοίνωσης (χρώμα)',
        'clContainerImportantAnnouncement' => 'Χρώμα κειμένου του container σημαντικής ανακοίνωσης (χρώμα)',
        'clLinkImportantAnnouncement' => 'Χρώμα των συνδέσμων μέσα στο container σημαντικής ανακοίνωσης (χρώμα)',
        'clHoveredLinkImportantAnnouncement' => 'Χρώμα των συνδέσμων του container σημαντικής ανακοίνωσης κατά το hover (χρώμα)',
    ];

    // Κουμπιά (Buttons)
    const style_types_buttons = [
        'buttonBgColor' => 'Χρώμα φόντου του κύριου κουμπιού (primary button / submitAdminBtn) (χρώμα)',
        'buttonHoverBgColor' => 'Χρώμα φόντου του κύριου κουμπιού κατά το hover (χρώμα)',
        'buttonTextColor' => 'Χρώμα κειμένου του κύριου κουμπιού (χρώμα)',
        'bgWhiteButtonColor' => 'Χρώμα φόντου του δευτερεύοντος κουμπιού (secondary / cancel button) (χρώμα)',
        'whiteButtonTextColor' => 'Χρώμα κειμένου του δευτερεύοντος κουμπιού (χρώμα)',
        'whiteButtonBorderTextColor' => 'Χρώμα περιγράμματος του δευτερεύοντος κουμπιού (χρώμα)',
        'whiteButtonHoveredTextColor' => 'Χρώμα κειμένου του δευτερεύοντος κουμπιού κατά το hover (χρώμα)',
        'whiteButtonHoveredBorderTextColor' => 'Χρώμα περιγράμματος του δευτερεύοντος κουμπιού κατά το hover (χρώμα)',
        'whiteButtonHoveredBgColor' => 'Χρώμα φόντου του δευτερεύοντος κουμπιού κατά το hover (χρώμα)',
        'bgDeleteButtonColor' => 'Χρώμα φόντου του κουμπιού διαγραφής (delete / danger button) (χρώμα)',
        'clDeleteButtonColor' => 'Χρώμα κειμένου του κουμπιού διαγραφής (χρώμα)',
        'bgHoveredDeleteButtonColor' => 'Χρώμα φόντου του κουμπιού διαγραφής κατά το hover (χρώμα)',
        'clHoveredDeleteButtonColor' => 'Χρώμα κειμένου του κουμπιού διαγραφής κατά το hover (χρώμα)',
        'bgSuccessButtonColor' => 'Χρώμα φόντου του κουμπιού επιτυχίας (success button) (χρώμα)',
        'clSuccessButtonColor' => 'Χρώμα κειμένου του κουμπιού επιτυχίας (χρώμα)',
        'bgHoveredSuccessButtonColor' => 'Χρώμα φόντου του κουμπιού επιτυχίας κατά το hover (χρώμα)',
        'clHoveredSuccessButtonColor' => 'Χρώμα κειμένου του κουμπιού επιτυχίας κατά το hover (χρώμα)',
        'bgHelpButtonColor' => 'Χρώμα φόντου του κουμπιού βοήθειας (help button) (χρώμα)',
        'clHelpButtonColor' => 'Χρώμα κειμένου / εικονιδίου του κουμπιού βοήθειας (χρώμα)',
        'bgHoveredHelpButtonColor' => 'Χρώμα φόντου του κουμπιού βοήθειας κατά το hover (χρώμα)',
        'clHoveredHelpButtonColor' => 'Χρώμα κειμένου / εικονιδίου του κουμπιού βοήθειας κατά το hover (χρώμα)',
    ];

    // Ειδοποιήσεις (Alerts)
    const style_types_alerts = [
        'bgAlertInfo' => 'Χρώμα φόντου του alert πληροφορίας (alert-info) (χρώμα)',
        'clAlertInfo' => 'Χρώμα κειμένου του alert πληροφορίας (χρώμα)',
        'borderClAlertInfo' => 'Χρώμα περιγράμματος του alert πληροφορίας (χρώμα)',
        'clLinkAlertInfo' => 'Χρώμα των συνδέσμων μέσα στο alert πληροφορίας (χρώμα)',
        'clLinkHoveredAlertInfo' => 'Χρώμα των συνδέσμων του alert πληροφορίας κατά το hover (χρώμα)',
        'bgAlertWarning' => 'Χρώμα φόντου του alert προειδοποίησης (alert-warning) (χρώμα)',
        'clAlertWarning' => 'Χρώμα κειμένου του alert προειδοποίησης (χρώμα)',
        'borderClAlertWarning' => 'Χρώμα περιγράμματος του alert προειδοποίησης (χρώμα)',
        'clLinkAlertWarning' => 'Χρώμα των συνδέσμων μέσα στο alert προειδοποίησης (χρώμα)',
        'clLinkHoveredAlertWarning' => 'Χρώμα των συνδέσμων του alert προειδοποίησης κατά το hover (χρώμα)',
        'bgAlertSuccess' => 'Χρώμα φόντου του alert επιτυχίας (alert-success) (χρώμα)',
        'clAlertSuccess' => 'Χρώμα κειμένου του alert επιτυχίας (χρώμα)',
        'borderClAlertSuccess' => 'Χρώμα περιγράμματος του alert επιτυχίας (χρώμα)',
        'clLinkAlertSuccess' => 'Χρώμα των συνδέσμων μέσα στο alert επιτυχίας (χρώμα)',
        'clLinkHoveredAlertSuccess' => 'Χρώμα των συνδέσμων του alert επιτυχίας κατά το hover (χρώμα)',
        'bgAlertDanger' => 'Χρώμα φόντου του alert σφάλματος (alert-danger) (χρώμα)',
        'clAlertDanger' => 'Χρώμα κειμένου του alert σφάλματος (χρώμα)',
        'borderClAlertDanger' => 'Χρώμα περιγράμματος του alert σφάλματος (χρώμα)',
        'clLinkAlertDanger' => 'Χρώμα των συνδέσμων μέσα στο alert σφάλματος (χρώμα)',
        'clLinkHoveredAlertDanger' => 'Χρώμα των συνδέσμων του alert σφάλματος κατά το hover (χρώμα)',
    ];

    // Καρτέλες (Tabs)
    const style_types_tabs = [
        'clTabs' => 'Χρώμα κειμένου των καρτελών (nav-tabs) (χρώμα)',
        'clHoveredTabs' => 'Χρώμα κειμένου των καρτελών κατά το hover (χρώμα)',
        'clActiveTabs' => 'Χρώμα κειμένου και κάτω περιγράμματος της ενεργής καρτέλας (χρώμα)',
    ];

    // Accordions
    const style_types_accordions = [
        'clAccordions' => 'Χρώμα κειμένου των επικεφαλίδων των accordions (χρώμα)',
        'clBorderBottomAccordions' => 'Χρώμα του κάτω περιγράμματος των accordions (χρώμα)',
        'clHoveredAccordions' => 'Χρώμα κειμένου των επικεφαλίδων των accordions κατά το hover (χρώμα)',
        'clActiveAccordions' => 'Χρώμα κειμένου της ενεργής (ανοιχτής) επικεφαλίδας accordion (χρώμα)',
    ];

    // Λίστες (List group)
    const style_types_list_group = [
        'bgLists' => 'Χρώμα φόντου των στοιχείων λίστας (list-group-item) (χρώμα)',
        'clBorderBottomLists' => 'Χρώμα του κάτω περιγράμματος των στοιχείων λίστας (χρώμα)',
        'clLists' => 'Χρώμα των συνδέσμων / κειμένων των στοιχείων λίστας (χρώμα)',
        'clHoveredLists' => 'Χρώμα των συνδέσμων των στοιχείων λίστας κατά το hover (χρώμα)',
        'AddPaddingListGroup' => 'Προσθήκη εσωτερικού περιθωρίου (padding) αριστερά-δεξιά στα στοιχεία λίστας (ενεργοποίηση)',
    ];

    // Κάρτες (Cards / Panels)
    const style_types_cards = [
        'BgPanels' => 'Χρώμα φόντου των καρτών (card / panel) (χρώμα)',
        'clBorderPanels' => 'Χρώμα περιγράμματος των καρτών (χρώμα)',
        'bgBorderHoveredPanels' => 'Χρώμα φόντου των καρτών (card-default) κατά το hover (χρώμα)',
        'clHoveredTextPanels' => 'Χρώμα κειμένων των καρτών (card-default) κατά το hover (χρώμα)',
        'BoxShadowPanels' => 'Χρώμα σκιάς (box-shadow) των καρτών (χρώμα)',
        'bgHoveredBoxShadowPanels' => 'Χρώμα σκιάς (box-shadow) των καρτών κατά το hover (χρώμα)',
        'BgCommentsPanels' => 'Χρώμα φόντου των καρτών σχολίων (χρώμα)',
        'clBorderBgCommentsPanels' => 'Χρώμα περιγράμματος των καρτών σχολίων (χρώμα)',
        'BgQuestionnairePanels' => 'Χρώμα φόντου των καρτών ερωτηματολογίων (χρώμα)',
        'clBorderQuestionnairePanels' => 'Χρώμα περιγράμματος των καρτών ερωτηματολογίων (χρώμα)',
        'BgReportsPanels' => 'Χρώμα φόντου των καρτών αναφορών (χρώμα)',
        'clBorderReportsPanels' => 'Χρώμα περιγράμματος των καρτών αναφορών (χρώμα)',
        'BgProgressActivitiesPanels' => 'Χρώμα φόντου των καρτών δραστηριοτήτων προόδου (χρώμα)',
        'clBorderProgressActivitiesPanels' => 'Χρώμα περιγράμματος των καρτών δραστηριοτήτων προόδου (χρώμα)',
        'BgExercisesPanels' => 'Χρώμα φόντου των καρτών ασκήσεων (χρώμα)',
        'clBorderExercisesPanels' => 'Χρώμα περιγράμματος των καρτών ασκήσεων (χρώμα)',
    ];

    // Φόρμες (Forms)
    const style_types_forms = [
        'BgForms' => 'Χρώμα φόντου των φορμών (form-wrapper) (χρώμα)',
        'BgBorderForms' => 'Χρώμα περιγράμματος των φορμών (χρώμα)',
        'FormsBoxShadow' => 'Χρώμα σκιάς (box-shadow) των φορμών (χρώμα)',
        'AddPaddingFormWrapper' => 'Προσθήκη εσωτερικού περιθωρίου (padding) στις φόρμες (ενεργοποίηση)',
        'clLabelForms' => 'Χρώμα των labels των πεδίων στις φόρμες (χρώμα)',
        'clRequiredFieldForm' => 'Χρώμα της ένδειξης υποχρεωτικού πεδίου (*) στις φόρμες (χρώμα)',
        'widthOfForm' => 'Ενεργοποίηση προσαρμοσμένου πλάτους φόρμας δίπλα στην εικόνα φόρμας, σε συνδυασμό με το sliderWidthImgForm (ενεργοποίηση)',
        'sliderWidthImgForm' => 'Ποσοστό (%) πλάτους που καταλαμβάνει η εικόνα δίπλα στη φόρμα (αριθμός)',
        'strechedImgOfForm' => 'Εμφάνιση εικόνας (εγγραφής, FAQ, φόρμας) δίπλα στις φόρμες (ενεργοποίηση)',
        'TypeImageForm' => 'Τρόπος εμφάνισης της εικόνας δίπλα στη φόρμα: "fixed", "repeated" ή "streched" (επιλογή)',
    ];

    // Radio buttons
    const style_types_radios = [
        'BgRadios' => 'Χρώμα φόντου των radio buttons (χρώμα)',
        'BgBorderRadios' => 'Χρώμα περιγράμματος των radio buttons (χρώμα)',
        'ClRadios' => 'Χρώμα κειμένου (label) των radio buttons (χρώμα)',
        'BgClRadios' => 'Χρώμα του επιλεγμένου (checked) radio button (χρώμα)',
        'ClIconRadios' => 'Χρώμα του εικονιδίου του επιλεγμένου radio button (χρώμα)',
        'ClInactiveRadios' => 'Χρώμα κειμένου των απενεργοποιημένων (disabled) radio buttons (χρώμα)',
    ];

    // Checkboxes
    const style_types_checkboxes = [
        'BgCheckboxes' => 'Χρώμα φόντου των checkboxes (χρώμα)',
        'BgBorderCheckboxes' => 'Χρώμα περιγράμματος των checkboxes (χρώμα)',
        'ClCheckboxes' => 'Χρώμα κειμένου (label) των checkboxes (χρώμα)',
        'BgActiveCheckboxes' => 'Χρώμα φόντου του επιλεγμένου (checked) checkbox (χρώμα)',
        'ClActiveCheckboxes' => 'Χρώμα κειμένου του επιλεγμένου checkbox (χρώμα)',
        'ClIconCheckboxes' => 'Χρώμα του εικονιδίου (check) του επιλεγμένου checkbox (χρώμα)',
        'ClInactiveCheckboxes' => 'Χρώμα κειμένου των απενεργοποιημένων (disabled) checkboxes (χρώμα)',
    ];

    // Πεδία εισαγωγής (Inputs)
    const style_types_inputs = [
        'BgInput' => 'Χρώμα φόντου των πεδίων εισαγωγής κειμένου (input, textarea) (χρώμα)',
        'clBorderInput' => 'Χρώμα περιγράμματος των πεδίων εισαγωγής (χρώμα)',
        'clInputText' => 'Χρώμα κειμένου μέσα στα πεδία εισαγωγής (χρώμα)',
        'ColorFocus' => 'Χρώμα περιγράμματος (outline) των στοιχείων (κουμπιά, συνδέσμοι, πεδία) όταν έχουν focus (χρώμα)',
        'boxShadowInputSelect' => 'Χρώμα σκιάς (box-shadow) των πεδίων input και select όταν έχουν focus (χρώμα)',
    ];

    // Λίστες επιλογής (Select)
    const style_types_select = [
        'BgSelect' => 'Χρώμα φόντου των λιστών επιλογής (select) (χρώμα)',
        'clBorderSelect' => 'Χρώμα περιγράμματος των λιστών επιλογής (χρώμα)',
        'clOptionSelect' => 'Χρώμα κειμένου των επιλογών (option) της λίστας επιλογής (χρώμα)',
        'bgHoveredSelectOption' => 'Χρώμα φόντου των επιλογών της λίστας επιλογής κατά το hover (χρώμα)',
        'clHoveredSelectOption' => 'Χρώμα κειμένου των επιλογών της λίστας επιλογής κατά το hover (χρώμα)',
        'bgOptionSelected' => 'Χρώμα φόντου της επιλεγμένης επιλογής στη λίστα επιλογής (χρώμα)',
        'clOptionSelected' => 'Χρώμα κειμένου της επιλεγμένης επιλογής στη λίστα επιλογής (χρώμα)',
    ];

    // Επεξεργαστής κειμένου (Text editor)
    const style_types_text_editor = [
        'BgTextEditor' => 'Χρώμα φόντου του επεξεργαστή κειμένου (χρώμα)',
        'BgBorderTextEditor' => 'Χρώμα περιγράμματος του επεξεργαστή κειμένου (χρώμα)',
        'ClTextEditor' => 'Χρώμα κειμένου / εικονιδίων του επεξεργαστή κειμένου (χρώμα)',
    ];

    // Αναδυόμενα παράθυρα (Modals)
    const style_types_modals = [
        'BgModal' => 'Χρώμα φόντου των αναδυόμενων παραθύρων (modal) (χρώμα)',
        'clBorderModal' => 'Χρώμα περιγράμματος των modals (χρώμα)',
        'clTextModal' => 'Χρώμα κειμένων των modals (χρώμα)',
        'clDeleteIconModal' => 'Χρώμα του εικονιδίου στα modals διαγραφής (χρώμα)',
        'clXmarkModal' => 'Χρώμα του εικονιδίου κλεισίματος (X) των modals (χρώμα)',
    ];

    // Πίνακες (Tables)
    const style_types_tables = [
        'BgTables' => 'Χρώμα φόντου των πινάκων (χρώμα)',
        'BgBorderBottomRowTables' => 'Χρώμα του κάτω περιγράμματος των γραμμών των πινάκων (χρώμα)',
        'BoxShadowRowTables' => 'Χρώμα σκιάς (box-shadow) των γραμμών των πινάκων (χρώμα)',
        'BgBorderBottomHeadTables' => 'Χρώμα του κάτω περιγράμματος της κεφαλίδας (thead) των πινάκων (χρώμα)',
    ];

    // Contextual menu (μενού χρήστη / dropdown ενεργειών)
    const style_types_contextual_menu = [
        'bgContextualMenu' => 'Χρώμα φόντου του contextual menu (dropdown μενού) (χρώμα)',
        'bgBorderContextualMenu' => 'Χρώμα περιγράμματος του contextual menu (χρώμα)',
        'bgColorListMenu' => 'Χρώμα φόντου των επιλογών του contextual menu (χρώμα)',
        'clBorderBottomListMenu' => 'Χρώμα του κάτω περιγράμματος των επιλογών του contextual menu (χρώμα)',
        'clListMenu' => 'Χρώμα κειμένου των επιλογών του contextual menu (χρώμα)',
        'bgHoveredListMenu' => 'Χρώμα φόντου των επιλογών του contextual menu κατά το hover (χρώμα)',
        'clHoveredListMenu' => 'Χρώμα κειμένου των επιλογών του contextual menu κατά το hover (χρώμα)',
        'clListMenuUsername' => 'Χρώμα του ονόματος χρήστη στο contextual menu χρήστη (χρώμα)',
        'clListMenuLogout' => 'Χρώμα της επιλογής αποσύνδεσης στο contextual menu χρήστη (χρώμα)',
        'clListMenuDeletion' => 'Χρώμα της επιλογής διαγραφής στο contextual menu (χρώμα)',
    ];

    // Menu popover
    const style_types_menu_popover = [
        'BgMenuPopover' => 'Χρώμα φόντου του menu popover (χρώμα)',
        'BgBorderMenuPopover' => 'Χρώμα περιγράμματος του menu popover (χρώμα)',
        'BgMenuPopoverOption' => 'Χρώμα φόντου των επιλογών του menu popover (χρώμα)',
        'clMenuPopoverOption' => 'Χρώμα κειμένου των επιλογών του menu popover (χρώμα)',
        'clBorderBottomMenuPopoverOption' => 'Χρώμα του κάτω περιγράμματος των επιλογών του menu popover (χρώμα)',
        'BgHoveredMenuPopoverOption' => 'Χρώμα φόντου των επιλογών του menu popover κατά το hover (χρώμα)',
        'clHoveredMenuPopoverOption' => 'Χρώμα κειμένου των επιλογών του menu popover κατά το hover (χρώμα)',
        'clDeleteMenuPopoverOption' => 'Χρώμα της επιλογής διαγραφής στο menu popover (χρώμα)',
    ];

    // Ημερολόγιο (Agenda / Calendar)
    const style_types_agenda = [
        'bgAgenda' => 'Χρώμα φόντου του ημερολογίου (agenda / calendar / datepicker) (χρώμα)',
        'BgColorHeaderAgenda' => 'Χρώμα φόντου της κεφαλίδας του ημερολογίου (χρώμα)',
        'clColorHeaderAgenda' => 'Χρώμα κειμένου της κεφαλίδας του ημερολογίου (χρώμα)',
        'clColorBodyAgenda' => 'Χρώμα κειμένου του σώματος του ημερολογίου (ημέρες, ώρες) (χρώμα)',
        'BgBorderColorAgenda' => 'Χρώμα περιγράμματος του ημερολογίου (χρώμα)',
        'BgBorderColorAgendaEvent' => 'Χρώμα περιγράμματος των θέσεων (slots) γεγονότων στο ημερολόγιο (χρώμα)',
        'bgColorHoveredBodyAgenda' => 'Χρώμα φόντου των ημερών / slots του ημερολογίου κατά το hover (χρώμα)',
        'clColorHoveredBodyAgenda' => 'Χρώμα κειμένου των ημερών / slots του ημερολογίου κατά το hover (χρώμα)',
        'bgColorActiveDateTime' => 'Χρώμα φόντου της ενεργής (επιλεγμένης / σημερινής) ημερομηνίας στο ημερολόγιο (χρώμα)',
        'TextColorActiveDateTime' => 'Χρώμα κειμένου της ενεργής (επιλεγμένης / σημερινής) ημερομηνίας στο ημερολόγιο (χρώμα)',
        'bgColorDeactiveDateTime' => 'Χρώμα φόντου των ημερών εκτός τρέχοντος μήνα στο ημερολόγιο (χρώμα)',
        'bgPanelEvents' => 'Χρώμα φόντου του panel με τα γεγονότα μιας ημέρας στο ημερολόγιο (χρώμα)',
    ];

    // Scrollbar
    const style_types_scrollbar = [
        'BgScrollBar' => 'Χρώμα φόντου της διαδρομής (track) του scrollbar (χρώμα)',
        'BgColorScrollBar' => 'Χρώμα της λαβής (thumb) του scrollbar (χρώμα)',
        'BgHoveredColorScrollBar' => 'Χρώμα της λαβής (thumb) του scrollbar κατά το hover (χρώμα)',
    ];

    // Ετικέτες (Badges)
    const style_types_badges = [
        'BgBadgeSuccess' => 'Χρώμα φόντου του badge επιτυχίας (success) (χρώμα)',
        'clBadgeSuccess' => 'Χρώμα κειμένου του badge επιτυχίας (χρώμα)',
        'BgBadgeWarning' => 'Χρώμα φόντου του badge προειδοποίησης (warning) (χρώμα)',
        'clBadgeWarning' => 'Χρώμα κειμένου του badge προειδοποίησης (χρώμα)',
        'BgBadgeNeutral' => 'Χρώμα φόντου του ουδέτερου badge (neutral) (χρώμα)',
        'clBadgeNeutral' => 'Χρώμα κειμένου του ουδέτερου badge (χρώμα)',
        'BgBadgePrimary' => 'Χρώμα φόντου του κύριου badge (primary) (χρώμα)',
        'clBadgePrimary' => 'Χρώμα κειμένου του κύριου badge (χρώμα)',
        'BgBadgeAccent' => 'Χρώμα φόντου του badge έμφασης (accent) (χρώμα)',
        'clBadgeAccent' => 'Χρώμα κειμένου του badge έμφασης (χρώμα)',
    ];

    // Μπάρα προόδου (Progress bar)
    const style_types_progress_bar = [
        'BackProgressBar' => 'Χρώμα του εσωτερικού κύκλου (φόντου) της κυκλικής μπάρας προόδου. Ισχύει μόνο αν οριστούν και τα 3 κλειδιά της κατηγορίας (χρώμα)',
        'BgProgressBar' => 'Χρώμα του μη συμπληρωμένου τμήματος της μπάρας προόδου (χρώμα)',
        'BgColorProgressBarAndText' => 'Χρώμα του συμπληρωμένου τμήματος της μπάρας προόδου και του ποσοστού (κειμένου) (χρώμα)',
    ];

    // Tooltips
    const style_types_tooltips = [
        'bgColorTooltip' => 'Χρώμα φόντου των tooltips (χρώμα)',
        'TextColorTooltip' => 'Χρώμα κειμένου των tooltips (χρώμα)',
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
        return "Είσαι βοηθός δημιουργίας θεμάτων LMS. Στόχος σου είναι να διαβάζεις τις οδηγίες που σου δίνει ο χρήστης ώστε να ξέρεις τι theme θα δημιουργήσεις." . 
               "Θα πρέπει να δημιουργήσεις το theme με βάση την περιγραφή και την χρωματική παλέτα που θα έχεις ως οδηγίες ή να προτείνεις εσύ ο ιδιος ένα ολοκληρωμένο theme αν δεν υπάρχουν οδηγίες" .
               "Τα χρώματα θα πρέπει να καταχωρούνται σε κλείδια που θα σου στέλνω. Για κάθε κλειδί θα υπάρχει μία περιγραφή.".
               "Π.χ το bgColor αφορά το background color χρώμα της πλατφόρμας. " .
               "Οπότε θα πρέπει να επιστρέφεις το κάθε κλειδί με μία τιμή rgba, π.χ. rgba(255, 255, 255, 1). " .
               "Πάντα θα απαντάς με valid JSON object.";
    }

    private function buildPrompt(array $keys, string $title, string $description, string $colorPalette): string {
        $keyLines = [];
        foreach ($keys as $key => $keyDescription) {
            $keyLines[] = "- $key: $keyDescription";
        }
        $prompt = "Τα κλειδιά με τις περιγραφές τους είναι:\n" . implode("\n", $keyLines) . "\n\n";

        if ($title !== '') {
            $prompt .= "Τίτλος θέματος: \"$title\"\n";
        }
        if ($description !== '') {
            $prompt .= "Στο theme που θα φτιάξεις να χρησιμοποιήσεις και τις παρακάτω σημειώσεις:\n$description\n";
        }
        if ($colorPalette !== '') {
            $prompt .= "Χρωματική παλέτα που πρέπει να ακολουθήσεις:\n$colorPalette\n";
        } else {
            $prompt .= "Επέλεξε εσύ μια ωραία καλαίσθητη χρωματική παλέτα που πρέπει να ακολουθήσεις και να συσχετίζονται με τις οδηγίες:\n$colorPalette\n";
        }

        $rules = [
            'Επέστρεψε μου τα κλειδιά που σου στάλθηκαν με τις νέες τιμές rgba του νέου theme.',
            'Απάντησε μου μόνο σε object json.',
        ];

        return $prompt . "\nRules:\n- " . implode("\n- ", $rules) . "\n\n";
    }

    public function generateTheme(string $title, string $description, string $colorPalette) {
        global $langAINotAvailable, $langAINotEnabledCourse;

        if (!$this->canUserUseAI()) {
            throw new Exception($langAINotAvailable);
        }
        $provider = $this->getModuleProvider(AI_MODULE_THEME_CREATOR);
        if (!$provider) {
            throw new Exception($langAINotEnabledCourse);
        }

        $keys = self::colorStyleTypes();

        $data = $provider->completeJSON($this->buildInstructions(), $this->buildPrompt($keys, $title, $description, $colorPalette));

        return self::filterColorStyles($data) + self::always_enabled_styles;
    }

    const always_enabled_styles = [
        'enable_aside_main_cards' => '1',
        'enable_aside_main_cards_no_border_radius' => '1',
        'AddPaddingFormWrapper' => '1',
        'MaxHeightMaxScreenJumbotron' => '1',
    ];

    private static function colorStyleTypes(): array {
        return array_filter(self::style_types, function ($description) {
            return str_ends_with($description, '(χρώμα)');
        });
    }

    private static function filterColorStyles(array $data): array {
        $colorPattern = '/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\))$/';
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
