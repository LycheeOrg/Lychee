<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2027 LycheeOrg.
 */

return [
    'preview' => [
        'title' => 'Προεπισκόπηση υδατογραφήματος',
        'se_required' => 'Η λειτουργία υδατογραφήματος απαιτεί την ενεργοποίηση του Lychee Supporter Edition (SE) ή του SE Preview.',

        'section_settings' => 'Ρυθμίσεις υδατογραφήματος',
        'section_preview' => 'Ζωντανή προεπισκόπηση',
        'disclaimer' => 'Αυτή η προεπισκόπηση δίνει μια ιδέα για την εμφάνιση του υδατογραφήματος. Το τελικό αποτέλεσμα στις πραγματικές φωτογραφίες σας μπορεί να διαφέρει ελαφρώς.',

        'watermark_photo_id' => 'ID εικόνας υδατογραφήματος',
        'watermark_photo_id_placeholder' => 'ID φωτογραφίας 24 χαρακτήρων',
        'watermark_photo_id_hint' => 'Το ID της φωτογραφίας που χρησιμοποιείται ως υδατογράφημα. Ανοίξτε μια φωτογραφία και αντιγράψτε τους τελευταίους 24 χαρακτήρες από το URL.',
        'watermark_photo_id_dark' => 'Dark Watermark Image ID',
        'watermark_photo_id_dark_hint' => 'Photo ID of the dark version of the watermark, with the same aspect ratio. Used on photos that are bright under the watermark.',

        'preview_photo_id' => 'ID φωτογραφίας φόντου',
        'preview_photo_id_placeholder' => 'ID φωτογραφίας 24 χαρακτήρων',
        'preview_photo_id_hint' => 'Εισαγάγετε ένα ID φωτογραφίας για χρήση ως φόντο της προεπισκόπησης.',
        'tone' => 'Watermark in preview',
        'tone_options' => [
            'auto' => 'Automatic',
            'light' => 'Light',
            'dark' => 'Dark',
        ],
        'brightness_dark' => 'Brightness under the watermark: :value % (threshold :threshold %) → dark watermark',
        'brightness_light' => 'Brightness under the watermark: :value % (threshold :threshold %) → light watermark',
        'brightness_unavailable' => 'Brightness not available in the browser for this photo: Automatic uses the light watermark.',

        'size' => 'Μέγεθος (:value%)',
        'opacity' => 'Αδιαφάνεια (:value%)',
        'position' => 'Θέση',
        'position_options' => [
            'top-left' => 'Πάνω αριστερά',
            'top' => 'Πάνω κέντρο',
            'top-right' => 'Πάνω δεξιά',
            'left' => 'Μέση αριστερά',
            'center' => 'Κέντρο',
            'right' => 'Μέση δεξιά',
            'bottom-left' => 'Κάτω αριστερά',
            'bottom' => 'Κάτω κέντρο',
            'bottom-right' => 'Κάτω δεξιά',
        ],

        'section_shift' => 'Μετατόπιση',
        'shift_type' => 'Μονάδα μετατόπισης',
        'shift_type_options' => [
            'relative' => 'Σχετική (%)',
            'absolute' => 'Απόλυτη (px)',
        ],
        'shift_type_hint' => 'Οι σχετικές μετατοπίσεις είναι ποσοστό του μεγέθους της εικόνας· οι απόλυτες είναι σταθερός αριθμός pixel.',
        'shift_mode_use_slider' => 'Χρήση ρυθμιστικού',
        'shift_mode_use_classic' => 'Χρήση αριθμητικού πεδίου',
        'shift_x' => 'Οριζόντια μετατόπιση (:value)',
        'shift_x_direction_options' => [
            'left' => 'Αριστερά',
            'right' => 'Δεξιά',
        ],
        'shift_y' => 'Κατακόρυφη μετατόπιση (:value)',
        'shift_y_direction_options' => [
            'up' => 'Πάνω',
            'down' => 'Κάτω',
        ],
        'reset_to_zero' => 'Επαναφορά στο 0',

        'load' => 'Φόρτωση',
        'save' => 'Αποθήκευση ρυθμίσεων',
        'saved' => 'Οι ρυθμίσεις υδατογραφήματος αποθηκεύτηκαν.',
        'save_error' => 'Αποτυχία αποθήκευσης των ρυθμίσεων υδατογραφήματος.',
        'save_requires_se' => 'Η αποθήκευση των ρυθμίσεων υδατογραφήματος απαιτεί πλήρη άδεια Supporter Edition (SE). Το SE Preview επιτρέπει μόνο την προεπισκόπηση του αποτελέσματος.',

        'no_watermark_image' => 'Δεν έχει ρυθμιστεί εικόνα υδατογραφήματος. Εισαγάγετε ένα ID φωτογραφίας υδατογραφήματος και πατήστε "Φόρτωση" για προεπισκόπηση.',
        'no_preview_photo' => 'Εισαγάγετε παραπάνω ένα ID φωτογραφίας φόντου για προεπισκόπηση του υδατογραφήματος.',
        'photo_load_error' => 'Δεν ήταν δυνατή η φόρτωση της φωτογραφίας. Βεβαιωθείτε ότι το ID είναι σωστό και ότι έχετε πρόσβαση σε αυτήν.',
        'watermark_load_error' => 'Δεν ήταν δυνατή η φόρτωση της εικόνας υδατογραφήματος. Βεβαιωθείτε ότι το ID της φωτογραφίας είναι σωστό.',
    ],
];
