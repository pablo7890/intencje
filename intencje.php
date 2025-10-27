<?php
/**
 * Plugin Name: Intencje mszalne
 * Description: Zaawansowany system intencji mszalnych z harmonogramami
 * Version: 2.0
 * Author: Twoja Parafia
 */

// Zabezpieczenie przed bezpośrednim dostępem
if (!defined('ABSPATH')) {
    exit;
}

// Definiujemy stałe pluginu
define('KI_PLUGIN_URL', plugin_dir_url(__FILE__));
define('KI_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('KI_DB_VERSION', '2.1');

// Główna klasa pluginu
class IntencjeMszalne {
    
    private $harmonogram;
    
    public function __construct() {
        $this->harmonogram = $this->get_harmonogram();
        add_action('init', array($this, 'init'));
        register_activation_hook(__FILE__, array($this, 'aktualizuj_baze'));
        add_action('plugins_loaded', array($this, 'sprawdz_wersje_bazy'));
    }
    
    /**
     * TWORZENIE NOWYCH TABEL
     */
    public function aktualizuj_baze() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Tabela harmonogramów rocznych
        $table_harmonogramy = $wpdb->prefix . 'msze_harmonogramy';
        $sql_harmonogramy = "CREATE TABLE $table_harmonogramy (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            rok smallint(4) NOT NULL,
            nazwa varchar(100) NOT NULL,
            status varchar(20) DEFAULT 'tworzony',
            data_utworzenia datetime DEFAULT CURRENT_TIMESTAMP,
            data_aktywacji datetime NULL,
            PRIMARY KEY (id),
            UNIQUE KEY rok (rok)
        ) $charset_collate;";
        
        // Tabela szablonów dni - ZMIENIONA!
        $table_szablony = $wpdb->prefix . 'msze_szablony';
        $sql_szablony = "CREATE TABLE $table_szablony (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            harmonogram_id mediumint(9) NOT NULL,
            typ_dnia varchar(20) NOT NULL,
            okres_nazwa varchar(50) NOT NULL,
            godziny_msz text NOT NULL,
            data_od date NULL,
            data_do date NULL,
            przekracza_lata tinyint(1) DEFAULT 0,
            PRIMARY KEY (id),
            KEY harmonogram_id (harmonogram_id),
            KEY okres_nazwa (okres_nazwa)
        ) $charset_collate;";
        
        // Tabela kalendarza (faktyczne dni)
        $table_kalendarz = $wpdb->prefix . 'msze_kalendarz';
        $sql_kalendarz = "CREATE TABLE $table_kalendarz (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            data date NOT NULL,
            typ_dnia varchar(20) NOT NULL,
            okres_specjalny varchar(50) DEFAULT '',
            godziny_msz text NOT NULL,
            status varchar(20) DEFAULT 'harmonogram',
            harmonogram_id mediumint(9) NOT NULL,
            data_utworzenia datetime DEFAULT CURRENT_TIMESTAMP,
            data_modyfikacji datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY data (data),
            KEY harmonogram_id (harmonogram_id),
            KEY typ_dnia (typ_dnia)
        ) $charset_collate;";
        
        // Tabela msze (faktyczne msze) - ZMODYFIKOWANA!
        $table_msze = $wpdb->prefix . 'msze';
        $sql_msze = "CREATE TABLE $table_msze (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            data date NOT NULL,
            godzina time NOT NULL,
            typ_mszy varchar(30) DEFAULT 'standardowa',
            uwagi text DEFAULT '',
            max_intencji smallint(3) DEFAULT 1,
            data_utworzenia datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY data_godzina (data, godzina),
            KEY data (data)
        ) $charset_collate;";

        // Tabela intencji - ZMODYFIKOWANA!
        $table_intencje = $wpdb->prefix . 'intencje_mszalne';
        $sql_intencje = "CREATE TABLE $table_intencje (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            msza_id mediumint(9) NOT NULL,
            intencja_text text NOT NULL,
            za_parafian tinyint(1) DEFAULT 0,
            ofiara decimal(10,2) DEFAULT 0.00,
            data_przyjecia date NOT NULL,
            kolejnosc smallint(3) DEFAULT 1,
            status varchar(20) DEFAULT 'aktywna',
            data_utworzenia datetime DEFAULT CURRENT_TIMESTAMP,
            data_modyfikacji datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY msza_id (msza_id),
            KEY data_przyjecia (data_przyjecia),
            KEY za_parafian (za_parafian),
            KEY status (status)
        ) $charset_collate;";
        
        // NOWA TABELA: Okresy specjalne z datami
        $table_okresy = $wpdb->prefix . 'msze_okresy_specjalne';
        $sql_okresy = "CREATE TABLE $table_okresy (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            harmonogram_id mediumint(9) NOT NULL,
            nazwa_okresu varchar(50) NOT NULL,
            data_od date NOT NULL,
            data_do date NOT NULL,
            typ_okresu varchar(20) DEFAULT 'standard',
            PRIMARY KEY (id),
            KEY harmonogram_id (harmonogram_id),
            KEY data_od (data_od),
            KEY data_do (data_do)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        dbDelta($sql_harmonogramy);
        dbDelta($sql_szablony);
        dbDelta($sql_kalendarz);
        dbDelta($sql_msze);
        dbDelta($sql_intencje);
        dbDelta($sql_okresy);
        
        add_option('ki_db_version', KI_DB_VERSION);
        
        //$this->wyczysc_stare_intencje();

        // Tworzymy domyślny harmonogram na bieżący rok
        $this->utworz_domyslny_harmonogram();
    }
    
    public function sprawdz_wersje_bazy() {
        if (get_option('ki_db_version') != KI_DB_VERSION) {
            $this->aktualizuj_baze();
        }
    }
    
    /**
     * DOMYŚLNY HARMONOGRAM
     */
    private function utworz_domyslny_harmonogram() {
        global $wpdb;
        
        $current_year = date('Y');
        $table_harmonogramy = $wpdb->prefix . 'msze_harmonogramy';
        
        // Sprawdzamy czy już istnieje harmonogram na ten rok
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table_harmonogramy WHERE rok = %d", 
            $current_year
        ));
        
        if (!$existing) {
            $wpdb->insert(
                $table_harmonogramy,
                array(
                    'rok' => $current_year,
                    'nazwa' => 'Harmonogram ' . $current_year,
                    'status' => 'aktywny',
                    'data_aktywacji' => current_time('mysql')
                ),
                array('%d', '%s', '%s', '%s')
            );
        }
    }
    
    // ... RESZTA METOD BĘDZIE DOPISYWANA W NASTĘPNYCH KROKACH ...
    
    private function get_harmonogram() {
        return array(
            'powszednie' => array('7:30', '8:30', '18:00', '19:00'),
            'niedziele' => array('7:30', '9:00', '10:00', '11:15', '12:30', '18:00'),
            'wyjatki' => array()
        );
    }

    public function get_godziny_dla_dnia($data) {
        global $wpdb;
        
        // 1. Najpierw szukamy w kalendarzu (z harmonogramu)
        $table_kalendarz = $wpdb->prefix . 'msze_kalendarz';
        $table_harmonogramy = $wpdb->prefix . 'msze_harmonogramy';
        
        $dzien = $wpdb->get_row($wpdb->prepare(
            "SELECT k.godziny_msz 
             FROM $table_kalendarz k 
             INNER JOIN $table_harmonogramy h ON k.harmonogram_id = h.id 
             WHERE k.data = %s AND h.status = 'aktywny'",
            $data
        ));
        
        // 2. Jeśli znaleziono w kalendarzu i są godziny
        if ($dzien && !empty($dzien->godziny_msz)) {
            $godziny = array_map('trim', explode(',', $dzien->godziny_msz));
            return array_filter($godziny); // Usuwa puste wartości
        }
        
        // 3. Fallback do starych godzin (tylko jeśli brak w harmonogramie)
        error_log("Brak godzin w harmonogramie dla daty: $data - używam fallback");
        $dzien_tygodnia = date('N', strtotime($data));
        
        if ($dzien_tygodnia == 7) {
            return $this->harmonogram['niedziele'];
        }
        
        return $this->harmonogram['powszednie'];
    }
    
    /**
     * ZAPISZ DATY OKRESU SPECJALNEGO (AJAX)
     */
    public function zapisz_daty_okresu() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        global $wpdb;
        $table_okresy = $wpdb->prefix . 'msze_okresy_specjalne';
        
        $harmonogram_id = intval($_POST['harmonogram_id']);
        $nazwa_okresu = sanitize_text_field($_POST['nazwa_okresu']);
        $data_od = sanitize_text_field($_POST['data_od']);
        $data_do = sanitize_text_field($_POST['data_do']);
        $typ_okresu = sanitize_text_field($_POST['typ_okresu']);
        
        // Sprawdzamy czy okres już istnieje
        $istniejacy = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table_okresy 
            WHERE harmonogram_id = %d AND nazwa_okresu = %s",
            $harmonogram_id, $nazwa_okresu
        ));
        
        if ($istniejacy) {
            // Aktualizujemy istniejący
            $wpdb->update(
                $table_okresy,
                array(
                    'data_od' => $data_od,
                    'data_do' => $data_do,
                    'typ_okresu' => $typ_okresu
                ),
                array('id' => $istniejacy),
                array('%s', '%s', '%s'),
                array('%d')
            );
        } else {
            // Tworzymy nowy
            $wpdb->insert(
                $table_okresy,
                array(
                    'harmonogram_id' => $harmonogram_id,
                    'nazwa_okresu' => $nazwa_okresu,
                    'data_od' => $data_od,
                    'data_do' => $data_do,
                    'typ_okresu' => $typ_okresu
                ),
                array('%d', '%s', '%s', '%s', '%s')
            );
        }
        
        wp_send_json_success('Daty okresu zapisane');
    }

    /**
     * POBIERZ DATY OKRESÓW (AJAX)
     */
    public function pobierz_daty_okresow() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        $harmonogram_id = intval($_POST['harmonogram_id']);
        
        global $wpdb;
        $table_okresy = $wpdb->prefix . 'msze_okresy_specjalne';
        
        $okresy = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_okresy WHERE harmonogram_id = %d",
            $harmonogram_id
        ));
        
        wp_send_json_success($okresy);
    }

    /**
     * AKTYWUJ HARMONOGRAM I GENERUJ KALENDARZ (AJAX)
     */
    public function aktywuj_harmonogram() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        $harmonogram_id = intval($_POST['harmonogram_id']);
        
        // 1. Zmień status harmonogramu na "aktywny"
        global $wpdb;
        $table_harmonogramy = $wpdb->prefix . 'msze_harmonogramy';
        
        $wpdb->update(
            $table_harmonogramy,
            array(
                'status' => 'aktywny',
                'data_aktywacji' => current_time('mysql')
            ),
            array('id' => $harmonogram_id),
            array('%s', '%s'),
            array('%d')
        );
        
        // 2. Wygeneruj kalendarz na cały rok
        $this->wygeneruj_kalendarz_roczny($harmonogram_id);
        
        wp_send_json_success('Harmonogram aktywowany i kalendarz wygenerowany');
    }

    /**
     * GENERUJ KALENDARZ NA CAŁY ROK
     */
    private function wygeneruj_kalendarz_roczny($harmonogram_id) {
        global $wpdb;
        
        $table_harmonogramy = $wpdb->prefix . 'msze_harmonogramy';
        $table_szablony = $wpdb->prefix . 'msze_szablony';
        $table_okresy = $wpdb->prefix . 'msze_okresy_specjalne';
        $table_kalendarz = $wpdb->prefix . 'msze_kalendarz';
        
        // Pobierz rok harmonogramu
        $harmonogram = $wpdb->get_row($wpdb->prepare(
            "SELECT rok FROM $table_harmonogramy WHERE id = %d",
            $harmonogram_id
        ));
        
        if (!$harmonogram) return;
        
        $rok = $harmonogram->rok;
        
        // Pobierz okresy specjalne dla tego harmonogramu
        $okresy_specjalne = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_okresy WHERE harmonogram_id = %d",
            $harmonogram_id
        ));
        
        // Generuj każdy dzień roku
        $data_start = $rok . '-01-01';
        $data_koniec = $rok . '-12-31';
        $current_date = $data_start;
        
        while (strtotime($current_date) <= strtotime($data_koniec)) {
            $dzien_tygodnia = date('N', strtotime($current_date));
            $typ_dnia = $this->okresl_typ_dnia($dzien_tygodnia);
            
            // Sprawdź czy to okres specjalny
            $okres_dla_dnia = $this->znajdz_okres_specjalny($current_date, $okresy_specjalne);
            $okres_nazwa = $okres_dla_dnia ? $okres_dla_dnia->nazwa_okresu : 'standard';
            
            // Znajdź szablon dla tego dnia i okresu
            $szablon = $this->znajdz_szablon($harmonogram_id, $typ_dnia, $okres_nazwa);
            
            $godziny_msz = $szablon ? $szablon->godziny_msz : '';
            
            // Zapisz dzień do kalendarza
            $wpdb->replace(
                $table_kalendarz,
                array(
                    'data' => $current_date,
                    'typ_dnia' => $typ_dnia,
                    'okres_specjalny' => $okres_nazwa,
                    'godziny_msz' => $godziny_msz,
                    'harmonogram_id' => $harmonogram_id,
                    'status' => 'harmonogram'
                ),
                array('%s', '%s', '%s', '%s', '%d', '%s')
            );
            
            $current_date = date('Y-m-d', strtotime($current_date . ' +1 day'));
        }
    }

    /**
     * OKREŚL TYP DNIA NA PODSTAWIE DNIA TYGODNIA
     */
    private function okresl_typ_dnia($dzien_tygodnia) {
        if ($dzien_tygodnia == 7) return 'niedziela'; // niedziela
        if ($dzien_tygodnia == 6) return 'sobota';    // sobota
        return 'powszedni';                           // powszednie
    }

    /**
     * ZNAJDŹ OKRES SPECJALNY DLA DATY
     */
    private function znajdz_okres_specjalny($data, $okresy_specjalne) {
        foreach ($okresy_specjalne as $okres) {
            if ($data >= $okres->data_od && $data <= $okres->data_do) {
                return $okres;
            }
        }
        return null;
    }

    /**
     * ZNAJDŹ SZABLON DLA TYPU DNIA I OKRESU
     */
    private function znajdz_szablon($harmonogram_id, $typ_dnia, $okres_nazwa) {
        global $wpdb;
        $table_szablony = $wpdb->prefix . 'msze_szablony';
        
        // Najpierw szukaj specyficznego szablonu
        $szablon = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_szablony 
            WHERE harmonogram_id = %d AND typ_dnia = %s AND okres_nazwa = %s",
            $harmonogram_id, $typ_dnia, $okres_nazwa
        ));
        
        if ($szablon) return $szablon;
        
        // Jeśli nie ma specyficznego, szukaj szablonu "wszystkie"
        $szablon_wszystkie = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_szablony 
            WHERE harmonogram_id = %d AND typ_dnia = 'wszystkie' AND okres_nazwa = %s",
            $harmonogram_id, $okres_nazwa
        ));
        
        if ($szablon_wszystkie) return $szablon_wszystkie;
        
        // Jeśli nie ma okresu specjalnego, użyj standardowego
        if ($okres_nazwa != 'standard') {
            return $this->znajdz_szablon($harmonogram_id, $typ_dnia, 'standard');
        }
        
        return null;
    }

    public function pobierz_czysta_intencje() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        $data = sanitize_text_field($_POST['data']);
        $godzina = sanitize_text_field($_POST['godzina']);
        
        $key = 'intencja_' . $data . '_' . str_replace(':', '', $godzina);
        $intencja = get_option($key, 'Wolna intencja');
        $za_parafian = get_option($key . '_za_parafian', 0);
        
        // DEBUG: Sprawdź co mamy w bazie
        error_log("=== POBERANIE INTENCJI ===");
        error_log("Key: $key");
        error_log("Intencja z bazy: " . $intencja);
        error_log("Za parafian z bazy: " . $za_parafian);
        error_log("===========================");
        
        // Zwróć dokładnie to co jest w bazie
        wp_send_json_success($intencja);
    }


    public function init() {
        // Rejestrujemy style i skrypty
        add_action('admin_enqueue_scripts', array($this, 'admin_scripts'));
        add_action('wp_enqueue_scripts', array($this, 'frontend_scripts'));
        
        // Menu admina
        add_action('admin_menu', array($this, 'admin_menu'));
        
        // Shortcode
        add_shortcode('intencje_mszalne', array($this, 'shortcode'));
        
        // AJAX
        add_action('wp_ajax_zapisz_intencje', array($this, 'zapisz_intencje'));
        
        // AJAX dla PDF
        add_action('wp_ajax_generuj_pdf_intencji', array($this, 'generuj_pdf_intencji'));
        add_action('wp_ajax_nopriv_generuj_pdf_intencji', array($this, 'generuj_pdf_intencji'));

        // NOWE: AJAX dla harmonogramów
        add_action('wp_ajax_utworz_harmonogram', array($this, 'utworz_harmonogram'));
        add_action('wp_ajax_pobierz_harmonogram', array($this, 'pobierz_harmonogram'));
        add_action('wp_ajax_zapisz_szablon', array($this, 'zapisz_szablon'));
        add_action('wp_ajax_aktywuj_harmonogram', array($this, 'aktywuj_harmonogram'));

        add_action('wp_ajax_pobierz_czysta_intencje', array($this, 'pobierz_czysta_intencje'));

        // AJAX dla wielu intencji
        add_action('wp_ajax_dodaj_intencje_do_mszy', array($this, 'dodaj_intencje_do_mszy'));
        add_action('wp_ajax_usun_intencje', array($this, 'usun_intencje'));
        add_action('wp_ajax_pobierz_intencje_mszy', array($this, 'pobierz_intencje_mszy_ajax'));
        add_action('wp_ajax_zmien_kolejnosc_intencji', array($this, 'zmien_kolejnosc_intencji'));

        add_action('wp_ajax_edytuj_intencje', array($this, 'edytuj_intencje'));


    }
    
    public function admin_scripts($hook) {
        if ($hook != 'toplevel_page_intencje-mszalne') {
            return;
        }
        
        wp_enqueue_script('jquery');
        wp_enqueue_script('ki-admin-js', KI_PLUGIN_URL . 'assets/admin.js', array('jquery'), '1.2', true);
        wp_enqueue_style('ki-admin-css', KI_PLUGIN_URL . 'assets/admin.css', array(), '1.2');
        
        // Debug - sprawdź czy CSS się ładuje
        add_action('admin_head', function() {
            echo '<!-- KI Admin CSS: ' . KI_PLUGIN_URL . 'assets/admin.css -->';
            echo '<style>.ki-test-debug { background: red !important; }</style>';
        });
        
        // Dane dla AJAX
        wp_localize_script('ki-admin-js', 'ki_ajax', array(
            'url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ki_nonce')
        ));
    }
    
    public function frontend_scripts() {
        wp_enqueue_style('ki-frontend-css', KI_PLUGIN_URL . 'assets/frontend.css', array(), '1.3');
        
        add_action('wp_head', function() {
            echo '<!-- KI Frontend CSS v1.3 -->';
            echo '<!-- Current time: ' . date('H:i:s') . ' -->';
        });
    }
    
    public function admin_menu() {
        add_menu_page(
            'Intencje mszalne',
            'Intencje mszalne',
            'manage_options',
            'intencje-mszalne',
            array($this, 'admin_page'),
            'dashicons-calendar-alt',
            30
        );

        // NOWA ZAKŁADKA: Harmonogramy
        add_submenu_page(
            'intencje-mszalne',
            'Harmonogramy mszy',
            'Harmonogramy',
            'manage_options',
            'intencje-harmonogramy',
            array($this, 'admin_page_harmonogramy')
        );
    }
    
    public function admin_page() {
        include KI_PLUGIN_PATH . 'templates/admin.php';
    }
    
    public function shortcode($atts) {
        // Pobierz aktywny harmonogram dla informacji
        global $wpdb;
        $table_harmonogramy = $wpdb->prefix . 'msze_harmonogramy';
        
        $aktywny_harmonogram = $wpdb->get_row(
            "SELECT * FROM $table_harmonogramy WHERE status = 'aktywny' LIMIT 1"
        );
        
        // Przekaż informację o harmonogramie do template
        $harmonogram_info = $aktywny_harmonogram ? 
            " (harmonogram {$aktywny_harmonogram->rok})" : 
            " (harmonogram tymczasowy)";
        
        // Przekaż do template jako zmienną
        $this->harmonogram_info = $harmonogram_info;
        
        ob_start();
        include KI_PLUGIN_PATH . 'templates/frontend.php';
        return ob_get_clean();
    }
    
    public function zapisz_intencje() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        $data = sanitize_text_field($_POST['data']);
        $godzina = sanitize_text_field($_POST['godzina']);
        $intencja = sanitize_textarea_field($_POST['intencja']);
        $za_parafian = isset($_POST['za_parafian']) ? intval($_POST['za_parafian']) : 0; // UPEWNIJ SIĘ ŻE TO JEST 0!
        $ofiara = $za_parafian ? 0.00 : floatval($_POST['ofiara']);
        
        // DEBUG: Zapisz co otrzymujemy
        error_log("=== ZAPIS INTENCJI ===");
        error_log("Data: $data");
        error_log("Godzina: $godzina"); 
        error_log("Intencja: $intencja");
        error_log("Za parafian: $za_parafian");
        error_log("Ofiara: $ofiara");
        error_log("POST za_parafian: " . ($_POST['za_parafian'] ?? 'BRAK'));
        error_log("======================");
        
        // TYLKO jeśli checkbox zaznaczony - ustaw "za parafian"
        if ($za_parafian == 1) {
            $intencja = "za parafian";
            error_log("USTAWIONO 'za parafian' bo checkbox zaznaczony");
        } else {
            error_log("NIE ustawiono 'za parafian' - checkbox NIE zaznaczony");
        }
        
        $key = 'intencja_' . $data . '_' . str_replace(':', '', $godzina);
        update_option($key, $intencja);
        update_option($key . '_za_parafian', $za_parafian);
        update_option($key . '_ofiara', $ofiara);
        
        // DEBUG: Sprawdź co zapisaliśmy
        error_log("ZAPISANO DO BAZY:");
        error_log("intencja=" . get_option($key));
        error_log("za_parafian=" . get_option($key . '_za_parafian'));
        error_log("ofiara=" . get_option($key . '_ofiara'));
        error_log("==========================");
        
        wp_send_json_success('Intencja zapisana!');
    }
    
    public function pobierz_intencje($data, $godzina) {
        $intencje = $this->pobierz_intencje_dla_mszy($data, $godzina);
        
        if (empty($intencje)) {
            return 'Wolna intencja';
        }
        
        // DEBUG: Sprawdź co pobieramy
        error_log("=== POBRANIE INTENCJI DLA WYŚWIETLENIA ===");
        error_log("Data: $data, Godzina: $godzina");
        
        // Połącz wszystkie intencje w jeden tekst
        $tekst_intencji = array();
        foreach ($intencje as $intencja) {
            $tekst = $intencja->intencja_text;
            
            // DEBUG każdej intencji
            error_log("Intencja ID {$intencja->id}: '{$intencja->intencja_text}', za_parafian={$intencja->za_parafian}, ofiara={$intencja->ofiara}");
            
            // POPRAWIONE: TYLKO gdy za_parafian = 1 dodajemy ikonkę
            if ($intencja->za_parafian == 1) {
                $tekst .= ' 🏛️';
                error_log("  -> DODANO ikonkę parafii");
            } else {
                error_log("  -> NIE dodano ikonki (za_parafian=0)");
                // Dla intencji NIE parafialnych - dodaj ofiarę TYLKO W ADMINIE
                if (is_admin() && $intencja->ofiara > 0) {
                    $tekst .= ' (' . number_format($intencja->ofiara, 2) . ' zł)';
                    error_log("  -> DODANO ofiarę: " . number_format($intencja->ofiara, 2) . " zł");
                }
            }
            
            $tekst_intencji[] = $tekst;
        }
        
        $result = implode(' | ', $tekst_intencji);
        error_log("Finalny tekst: $result");
        error_log("=============================");
        
        return $result;
    }

    public function przetlumacz_dzien($dzien_en) {
        $tlumaczenia = array(
            'Mon' => 'Poniedziałek',
            'Tue' => 'Wtorek', 
            'Wed' => 'Środa',
            'Thu' => 'Czwartek',
            'Fri' => 'Piątek',
            'Sat' => 'Sobota',
            'Sun' => 'Niedziela'
        );
        return $tlumaczenia[$dzien_en] ?? $dzien_en;
    }


    /**
     * NOWA STRONA: ZARZĄDZANIE HARMONOGRAMAMI
     */
    public function admin_page_harmonogramy() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        global $wpdb;
        $table_harmonogramy = $wpdb->prefix . 'msze_harmonogramy';
        
        // SPRAWDZAMY CZY EDYCJA HARMONOGRAMU
        $edytuj_id = isset($_GET['edytuj']) ? intval($_GET['edytuj']) : 0;
        
        if ($edytuj_id > 0) {
            // POKAŻ STRONĘ EDYCJI HARMONOGRAMU
            $harmonogram = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table_harmonogramy WHERE id = %d", 
                $edytuj_id
            ));
            
            if (!$harmonogram) {
                echo '<div class="error"><p>Harmonogram nie istnieje</p></div>';
                return;
            }
            
            if ($harmonogram->status !== 'tworzony') {
                echo '<div class="error"><p>Tylko harmonogramy w przygotowaniu można edytować</p></div>';
                return;
            }
            
            include KI_PLUGIN_PATH . 'templates/edytuj-harmonogram.php';
            return;
        }
        
        // POKAŻ LISTĘ HARMONOGRAMÓW (dotychczasowy kod)
        $harmonogramy = $wpdb->get_results("
            SELECT * FROM $table_harmonogramy 
            ORDER BY rok DESC
        ");
        
        include KI_PLUGIN_PATH . 'templates/harmonogramy.php';
    }


    public function wyczysc_stare_intencje() {
        global $wpdb;
        
        // Usuń wszystkie stare intencje z wp_options
        $result = $wpdb->query(
            "DELETE FROM {$wpdb->options} 
             WHERE option_name LIKE 'intencja_%'"
        );
        
        error_log("Wyczyściono stare intencje: " . $result . " rekordów usuniętych");
    }


    /**
     * UTWÓRZ NOWY HARMONOGRAM (AJAX)
     */
    public function utworz_harmonogram() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        global $wpdb;
        $table_harmonogramy = $wpdb->prefix . 'msze_harmonogramy';
        
        $rok = intval($_POST['rok']);
        $kopiuj_z_roku = isset($_POST['kopiuj_z_roku']) ? intval($_POST['kopiuj_z_roku']) : null;
        
        // Sprawdzamy czy rok już istnieje
        $istniejacy = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table_harmonogramy WHERE rok = %d", 
            $rok
        ));
        
        if ($istniejacy) {
            wp_send_json_error('Harmonogram na rok ' . $rok . ' już istnieje');
        }
        
        // Tworzymy nowy harmonogram
        $wpdb->insert(
            $table_harmonogramy,
            array(
                'rok' => $rok,
                'nazwa' => 'Harmonogram ' . $rok,
                'status' => 'tworzony'
            ),
            array('%d', '%s', '%s')
        );
        
        $nowy_id = $wpdb->insert_id;
        
        // Kopiujemy szablony jeśli wybrano
        if ($kopiuj_z_roku) {
            $this->kopiuj_szablony_z_roku($kopiuj_z_roku, $nowy_id);
        }
        
        wp_send_json_success(array(
            'id' => $nowy_id,
            'message' => 'Utworzono harmonogram na rok ' . $rok
        ));
    }

    /**
     * KOPIUJ SZABLONY Z INNEGO ROKU
     */
    private function kopiuj_szablony_z_roku($rok_zrodlowy, $harmonogram_id_cel) {
        global $wpdb;
        
        $table_harmonogramy = $wpdb->prefix . 'msze_harmonogramy';
        $table_szablony = $wpdb->prefix . 'msze_szablony';
        
        // Znajdź ID harmonogramu źródłowego
        $harmonogram_zrodlo = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table_harmonogramy WHERE rok = %d", 
            $rok_zrodlowy
        ));
        
        if (!$harmonogram_zrodlo) return;
        
        // Pobierz szablony źródłowe
        $szablony = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_szablony WHERE harmonogram_id = %d",
            $harmonogram_zrodlo
        ));
        
        // Skopiuj szablony
        foreach ($szablony as $szablon) {
            $wpdb->insert(
                $table_szablony,
                array(
                    'harmonogram_id' => $harmonogram_id_cel,
                    'typ_dnia' => $szablon->typ_dnia,
                    'okres_nazwa' => $szablon->okres_nazwa,
                    'godziny_msz' => $szablon->godziny_msz
                ),
                array('%d', '%s', '%s', '%s')
            );
        }
    }

    /**
     * POBIERZ SZABLONY HARMONOGRAMU (AJAX)
     */
    public function pobierz_harmonogram() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        $harmonogram_id = intval($_POST['harmonogram_id']);
        
        global $wpdb;
        $table_szablony = $wpdb->prefix . 'msze_szablony';
        
        $szablony = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_szablony WHERE harmonogram_id = %d ORDER BY typ_dnia, okres_nazwa",
            $harmonogram_id
        ));
        
        // Domyślne szablony jeśli brak
        if (empty($szablony)) {
            $szablony = $this->utworz_domyslne_szablony();
        }
        
        wp_send_json_success($szablony);
    }

    /**
     * DOMYŚLNE SZABLONY
     */
    private function utworz_domyslne_szablony() {
        return array(
            (object) array(
                'id' => 0,
                'typ_dnia' => 'powszedni',
                'okres_nazwa' => 'standard',
                'godziny_msz' => '07:30,08:30,18:00,19:00'
            ),
            (object) array(
                'id' => 0,
                'typ_dnia' => 'sobota',
                'okres_nazwa' => 'standard', 
                'godziny_msz' => '07:30,08:30,18:00'
            ),
            (object) array(
                'id' => 0,
                'typ_dnia' => 'niedziela',
                'okres_nazwa' => 'standard',
                'godziny_msz' => '07:30,09:00,10:15,11:15,12:30,18:00'
            ),
            (object) array(
                'id' => 0, 
                'typ_dnia' => 'powszedni',
                'okres_nazwa' => 'adwent',
                'godziny_msz' => '06:30,08:30,18:00,19:00'
            ),
            (object) array(
                'id' => 0,
                'typ_dnia' => 'sobota',
                'okres_nazwa' => 'adwent',
                'godziny_msz' => '06:30,08:30,18:00'
            ),
            (object) array(
                'id' => 0,
                'typ_dnia' => 'wszystkie',
                'okres_nazwa' => 'Boże Narodzenie',
                'godziny_msz' => '00:00,09:00,10:15,11:15,12:30,18:00'
            ),
            (object) array(
                'id' => 0,
                'typ_dnia' => 'wszystkie', 
                'okres_nazwa' => 'Wielki Piątek',
                'godziny_msz' => ''
            )
        );
    }

    /**
     * ZAPISZ SZABLON (AJAX)
     */
    public function zapisz_szablon() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        global $wpdb;
        $table_szablony = $wpdb->prefix . 'msze_szablony';
        
        $harmonogram_id = intval($_POST['harmonogram_id']);
        $typ_dnia = sanitize_text_field($_POST['typ_dnia']);
        $okres_nazwa = sanitize_text_field($_POST['okres_nazwa']);
        $godziny_msz = sanitize_text_field($_POST['godziny_msz']);
        
        // Sprawdzamy czy szablon już istnieje
        $istniejacy = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table_szablony 
            WHERE harmonogram_id = %d AND typ_dnia = %s AND okres_nazwa = %s",
            $harmonogram_id, $typ_dnia, $okres_nazwa
        ));
        
        if ($istniejacy) {
            // Aktualizujemy istniejący
            $wpdb->update(
                $table_szablony,
                array('godziny_msz' => $godziny_msz),
                array('id' => $istniejacy),
                array('%s'),
                array('%d')
            );
        } else {
            // Tworzymy nowy
            $wpdb->insert(
                $table_szablony,
                array(
                    'harmonogram_id' => $harmonogram_id,
                    'typ_dnia' => $typ_dnia,
                    'okres_nazwa' => $okres_nazwa,
                    'godziny_msz' => $godziny_msz
                ),
                array('%d', '%s', '%s', '%s')
            );
        }
        
        wp_send_json_success('Szablon zapisany');
    }


    /*
    *
    * PDF
    *
    */
    public function generuj_pdf_intencji() {
        // Sprawdzamy nonce dla bezpieczeństwa
        check_ajax_referer('ki_nonce', 'nonce');
        
        // Pobieramy datę z requestu
        $data_start = isset($_POST['data_start']) ? sanitize_text_field($_POST['data_start']) : date('Y-m-d');
        $niedziela = date('Y-m-d', strtotime('sunday last week', strtotime($data_start)));
        
        // Generujemy PDF
        $this->utworz_pdf($niedziela);
        
        wp_die();
    }
    
    private function utworz_pdf($niedziela) {
        // Ładujemy TCPDF
        require_once KI_PLUGIN_PATH . 'tcpdf/tcpdf.php';
        
        // Tworzymy PDF
        $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        
        // Ustawienia dokumentu
        $pdf->SetCreator('Intencje Mszalne');
        $pdf->SetAuthor('Parafia');
        $pdf->SetTitle('Intencje mszalne');
        $pdf->SetSubject('Intencje mszalne');
        $pdf->SetKeywords('intencje, msze, parafia');
        
        // Ustawienia marginesów
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetHeaderMargin(5);
        $pdf->SetFooterMargin(10);
        
        // Automatyczne break strony
        $pdf->SetAutoPageBreak(TRUE, 15);
        
        // Ustawienia czcionki
        $pdf->SetFont('dejavusans', '', 10);
        
        // Dodajemy stronę
        $pdf->AddPage();
        
        // Nagłówek PDF
        $this->dodaj_naglowek_pdf($pdf, $niedziela);
        
        // Zawartość PDF - intencje
        $this->dodaj_intencje_pdf($pdf, $niedziela);
        
        // Wyjście PDF
        $nazwa_pliku = 'intencje_mszalne_' . date('Y-m-d', strtotime($niedziela)) . '.pdf';
        $pdf->Output($nazwa_pliku, 'D'); // 'D' = download
    }
    
    private function dodaj_naglowek_pdf($pdf, $niedziela) {
        $tydzien_od = date('d.m.Y', strtotime($niedziela));
        $tydzien_do = date('d.m.Y', strtotime($niedziela . ' +6 days'));
        
        // Tytuł
        $pdf->SetFont('dejavusans', 'B', 16);
        $pdf->Cell(0, 10, 'INTENCJE MSZALNE', 0, 1, 'C');
        
        // Tydzień
        $pdf->SetFont('dejavusans', 'B', 12);
        $pdf->Cell(0, 8, "Tydzień: $tydzien_od - $tydzien_do", 0, 1, 'C');
        
        // Data generowania
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->Cell(0, 6, 'Wygenerowano: ' . date('d.m.Y H:i'), 0, 1, 'C');
        
        // Linia separator
        $pdf->Line(15, $pdf->GetY(), 195, $pdf->GetY());
        $pdf->Ln(8);
    }
    
    private function dodaj_intencje_pdf($pdf, $niedziela) {
        // Generujemy dni tygodnia
        $dni_tygodnia = array();
        for ($i = 0; $i < 7; $i++) {
            $data = date('Y-m-d', strtotime($niedziela . " +$i days"));
            $dni_tygodnia[] = array(
                'data' => $data,
                'nazwa' => $this->przetlumacz_dzien(date('D', strtotime($data))),
                'pelna_data' => date('d.m.Y', strtotime($data))
            );
        }
        
        $pdf->SetFont('dejavusans', '', 10);
        
        foreach ($dni_tygodnia as $dzien) {
            $godziny_dnia = $this->get_godziny_dla_dnia($dzien['data']);
            
            if (!empty($godziny_dnia)) {
                // Nagłówek dnia
                $pdf->SetFont('dejavusans', 'B', 11);
                $pdf->SetFillColor(240, 240, 240);
                $pdf->Cell(0, 8, $dzien['nazwa'] . ' - ' . $dzien['pelna_data'], 0, 1, 'L', true);
                $pdf->Ln(2);
                
                // Intencje dla dnia
                foreach ($godziny_dnia as $godzina) {
                    $intencja = $this->pobierz_intencje($dzien['data'], $godzina);
                    
                    $pdf->SetFont('dejavusans', 'B', 9);
                    $pdf->Cell(15, 6, $godzina, 0, 0, 'L');
                    
                    $pdf->SetFont('dejavusans', '', 9);
                    $pdf->MultiCell(0, 6, $intencja, 0, 'L');
                    
                    $pdf->Ln(2);
                }
                
                $pdf->Ln(4);
            }
            
            // Sprawdzamy czy potrzebna nowa strona
            if ($pdf->GetY() > 250) {
                $pdf->AddPage();
                $this->dodaj_naglowek_pdf($pdf, $niedziela);
            }
        }
    }

 
    /**
     * DODAJ NOWĄ INTENCJĘ DO ISTNIEJĄCEJ MSZY - NAPRAWIONA!
     */
    public function dodaj_intencje_do_mszy() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        global $wpdb;
        $table_msze = $wpdb->prefix . 'msze';
        $table_intencje = $wpdb->prefix . 'intencje_mszalne';
        
        $data = sanitize_text_field($_POST['data']);
        $godzina = sanitize_text_field($_POST['godzina']);
        $intencja = sanitize_textarea_field($_POST['intencja']);
        
        // DEBUG: Sprawdź co przychodzi
        error_log("=== DODAWANIE INTENCJI ===");
        error_log("Data: $data");
        error_log("Godzina: $godzina");
        error_log("Intencja: $intencja");
        error_log("Za parafian RAW: " . ($_POST['za_parafian'] ?? 'BRAK'));
        error_log("Ofiara RAW: " . ($_POST['ofiara'] ?? 'BRAK'));
        
        // NAPRAWIONE: Prawidłowe sprawdzenie wartości za_parafian
        $za_parafian = 0;
        if (isset($_POST['za_parafian'])) {
            $za_parafian = intval($_POST['za_parafian']);
            // Dodatkowe sprawdzenie - czasami może być string '0' lub '1'
            if ($_POST['za_parafian'] === '1' || $_POST['za_parafian'] === 1) {
                $za_parafian = 1;
            } else {
                $za_parafian = 0;
            }
        }
        error_log("Za parafian ostateczne: " . $za_parafian);
        
        // POPRAWIONE: Prawidłowe ustawienie ofiary
        $ofiara = 0.00;
        if ($za_parafian) {
            $ofiara = 0.00;
            error_log("Ofiara ustawiona na 0.00 (za parafian)");
        } else {
            $ofiara = isset($_POST['ofiara']) ? floatval($_POST['ofiara']) : 0.00;
            error_log("Ofiara: $ofiara");
        }
        
        error_log("Ostateczne: za_parafian=$za_parafian, ofiara=$ofiara");
        
        // Znajdź lub utwórz msze
        $msza = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_msze WHERE data = %s AND godzina = %s",
            $data, $godzina
        ));
        
        if (!$msza) {
            $wpdb->insert(
                $table_msze,
                array(
                    'data' => $data,
                    'godzina' => $godzina,
                    'max_intencji' => 5,
                    'typ_mszy' => 'standardowa'
                ),
                array('%s', '%s', '%d', '%s')
            );
            $msza_id = $wpdb->insert_id;
            error_log("Utworzono nową mszę ID: $msza_id");
        } else {
            $msza_id = $msza->id;
            error_log("Znaleziono mszę ID: $msza_id");
        }
        
        // Sprawdź ile jest już intencji
        $liczba_intencji = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_intencje 
            WHERE msza_id = %d AND status = 'aktywna'",
            $msza_id
        ));
        
        error_log("Aktualna liczba intencji: $liczba_intencji");
        
        $max_intencji = $msza->max_intencji ?? 5;
        
        if ($liczba_intencji >= $max_intencji) {
            wp_send_json_error("Osiągnięto maksymalną liczbę intencji ($max_intencji) dla tej mszy");
        }
        
        // Dodaj nową intencję
        $result = $wpdb->insert(
            $table_intencje,
            array(
                'msza_id' => $msza_id,
                'intencja_text' => $intencja,
                'za_parafian' => $za_parafian,
                'ofiara' => $ofiara,
                'data_przyjecia' => current_time('mysql'),
                'kolejnosc' => $liczba_intencji + 1
            ),
            array('%d', '%s', '%d', '%f', '%s', '%d')
        );
        
        if ($result === false) {
            error_log("BŁĄD BAZY: " . $wpdb->last_error);
            wp_send_json_error('Błąd zapisu do bazy');
        }
        
        $intencja_id = $wpdb->insert_id;
        error_log("SUKCES: Dodano intencję ID: $intencja_id");
        error_log("==========================");
        
        wp_send_json_success(array(
            'message' => 'Dodano intencję!',
            'intencja_id' => $intencja_id,
            'liczba_intencji' => $liczba_intencji + 1
        ));
    }


    /**
     * POBIERZ INTENCJE DLA MSZY - Z DEBUGOWANIEM
     */
    public function pobierz_intencje_dla_mszy($data, $godzina) {
        global $wpdb;
        $table_msze = $wpdb->prefix . 'msze';
        $table_intencje = $wpdb->prefix . 'intencje_mszalne';
        
        $msza = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_msze WHERE data = %s AND godzina = %s",
            $data, $godzina
        ));
        
        if (!$msza) {
            error_log("Brak mszy dla: $data $godzina");
            return array();
        }
        
        $intencje = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_intencje 
            WHERE msza_id = %d AND status = 'aktywna'
            ORDER BY kolejnosc ASC",
            $msza->id
        ));
        
        error_log("Pobrano " . count($intencje) . " intencji dla mszy ID: {$msza->id}");
        foreach ($intencje as $intencja) {
            error_log("Intencja {$intencja->id}: '{$intencja->intencja_text}', za_parafian={$intencja->za_parafian}, ofiara={$intencja->ofiara}");
        }
        
        return $intencje;
    }

    /**
     * POBIERZ INTENCJE MSZY (AJAX) - Z DEBUGOWANIEM
     */
    public function pobierz_intencje_mszy_ajax() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        $data = sanitize_text_field($_POST['data']);
        $godzina = sanitize_text_field($_POST['godzina']);
        
        error_log("=== POBERANIE INTENCJI MSZY ===");
        error_log("Data: $data, Godzina: $godzina");
        
        $intencje = $this->pobierz_intencje_dla_mszy($data, $godzina);
        
        error_log("Znaleziono intencji: " . count($intencje));
        foreach ($intencje as $intencja) {
            error_log("Intencja ID: {$intencja->id}, Text: {$intencja->intencja_text}, Za parafian: {$intencja->za_parafian}, Ofiara: {$intencja->ofiara}");
        }
        error_log("==============================");
        
        wp_send_json_success($intencje);
    }

    /**
     * USUŃ INTENCJĘ
     */
    public function usun_intencje() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        global $wpdb;
        $table_intencje = $wpdb->prefix . 'intencje_mszalne';
        
        $intencja_id = intval($_POST['intencja_id']);
        
        $wpdb->update(
            $table_intencje,
            array('status' => 'usunieta'),
            array('id' => $intencja_id),
            array('%s'),
            array('%d')
        );
        
        wp_send_json_success('Intencja usunięta');
    }


    /**
     * ZMIEŃ KOLEJNOŚĆ INTENCJI - POPRAWIONA!
     */
    public function zmien_kolejnosc_intencji() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        global $wpdb;
        $table_intencje = $wpdb->prefix . 'intencje_mszalne';
        
        $intencja_id = intval($_POST['intencja_id']);
        $kierunek = sanitize_text_field($_POST['kierunek']); // 'up' lub 'down'
        
        error_log("=== ZMIANA KOLEJNOŚCI ===");
        error_log("Intencja ID: $intencja_id, Kierunek: $kierunek");
        
        // Pobierz aktualną intencję
        $intencja = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table_intencje WHERE id = %d AND status = 'aktywna'",
            $intencja_id
        ));
        
        if (!$intencja) {
            error_log("BŁĄD: Intencja nie istnieje lub nieaktywna");
            wp_send_json_error('Intencja nie istnieje');
        }
        
        error_log("Aktualna kolejność: {$intencja->kolejnosc}, Msza ID: {$intencja->msza_id}");
        
        // Pobierz WSZYSTKIE intencje dla tej mszy
        $wszystkie_intencje = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table_intencje 
            WHERE msza_id = %d AND status = 'aktywna'
            ORDER BY kolejnosc ASC",
            $intencja->msza_id
        ));
        
        error_log("Liczba intencji dla mszy: " . count($wszystkie_intencje));
        
        // Znajdź aktualny index
        $aktualny_index = -1;
        foreach ($wszystkie_intencje as $index => $item) {
            if ($item->id == $intencja_id) {
                $aktualny_index = $index;
                break;
            }
        }
        
        if ($aktualny_index === -1) {
            error_log("BŁĄD: Nie znaleziono intencji w liście");
            wp_send_json_error('Błąd wewnętrzny');
        }
        
        // Sprawdź czy można przesunąć
        if ($kierunek === 'up' && $aktualny_index > 0) {
            $sasiedni_index = $aktualny_index - 1;
        } elseif ($kierunek === 'down' && $aktualny_index < count($wszystkie_intencje) - 1) {
            $sasiedni_index = $aktualny_index + 1;
        } else {
            error_log("BŁĄD: Nie można przesunąć (kraniec listy)");
            wp_send_json_error('Nie można przesunąć');
        }
        
        $sasiednia_intencja = $wszystkie_intencje[$sasiedni_index];
        
        error_log("Sąsiad ID: {$sasiednia_intencja->id}, Kolejność: {$sasiednia_intencja->kolejnosc}");
        
        // Zamień kolejności
        $result1 = $wpdb->update(
            $table_intencje,
            array('kolejnosc' => $sasiednia_intencja->kolejnosc),
            array('id' => $intencja_id),
            array('%d'),
            array('%d')
        );
        
        $result2 = $wpdb->update(
            $table_intencje,
            array('kolejnosc' => $intencja->kolejnosc),
            array('id' => $sasiednia_intencja->id),
            array('%d'),
            array('%d')
        );
        
        error_log("Wynik zamiany: $result1, $result2");
        
        if ($result1 !== false && $result2 !== false) {
            error_log("SUKCES: Kolejność zmieniona");
            wp_send_json_success('Kolejność zmieniona');
        } else {
            error_log("BŁĄD BAZY: " . $wpdb->last_error);
            wp_send_json_error('Błąd bazy danych');
        }
    }

    /**
     * EDYTUJ INTENCJĘ
     */
    public function edytuj_intencje() {
        check_ajax_referer('ki_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Brak uprawnień');
        }
        
        global $wpdb;
        $table_intencje = $wpdb->prefix . 'intencje_mszalne';
        
        $intencja_id = intval($_POST['intencja_id']);
        $intencja_text = sanitize_textarea_field($_POST['intencja']);
        $za_parafian = isset($_POST['za_parafian']) ? 1 : 0;
        $ofiara = $za_parafian ? 0.00 : floatval($_POST['ofiara']);
        
        error_log("=== EDYCJA INTENCJI ===");
        error_log("ID: $intencja_id, Text: $intencja_text, Za parafian: $za_parafian, Ofiara: $ofiara");
        
        $result = $wpdb->update(
            $table_intencje,
            array(
                'intencja_text' => $intencja_text,
                'za_parafian' => $za_parafian,
                'ofiara' => $ofiara,
                'data_modyfikacji' => current_time('mysql')
            ),
            array('id' => $intencja_id),
            array('%s', '%d', '%f', '%s'),
            array('%d')
        );
        
        if ($result !== false) {
            error_log("SUKCES: Intencja zaktualizowana");
            wp_send_json_success('Intencja zaktualizowana');
        } else {
            error_log("BŁĄD: " . $wpdb->last_error);
            wp_send_json_error('Błąd aktualizacji intencji');
        }
    }

}

// Uruchamiamy plugin
new IntencjeMszalne();