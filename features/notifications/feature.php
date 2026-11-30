<?php

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

require_once dirname(__DIR__) . '/user/Graham_FamilyTreeUser.php';

use jtgraham38\jgwordpresskit\PluginFeature;

/**
 * Daily WP-Cron mail for birthdays, anniversaries, and remembrances.
 *
 * Each person always receives their own birthday and anniversary notes.
 * Notes about other people follow that person's email preference:
 * all, immediate family (parents, siblings, children), or none.
 */
class FamilyTree_NotificationsFeature extends PluginFeature {

    /**
     * Register filters for this feature.
     */
    public function add_filters() {
        // No filters yet.
    }

    /**
     * Schedule the daily notification run.
     */
    public function add_actions() {
        add_action('init', array($this, 'schedule_notifications'));
        add_action($this->prefixed('send_date_notifications'), array($this, 'send_date_notifications'));
    }

    /**
     * Ensure the daily cron event exists.
     */
    public function schedule_notifications() {
        $hook = $this->prefixed('send_date_notifications');
        if (wp_next_scheduled($hook)) {
            return;
        }

        // First run is due immediately; after that WordPress repeats it daily.
        wp_schedule_event(time(), 'daily', $hook);
    }

    /**
     * Send today's birthday, anniversary, and remembrance emails.
     */
    public function send_date_notifications() {
        $user_ids = get_users(array(
            'fields' => 'ID',
            'number' => -1,
        ));

        $today = current_time('Y-m-d');
        $year = (int) substr($today, 0, 4);

        // Load every profile once, then match dates against that list.
        $people = array();
        foreach ($user_ids as $user_id) {
            $person = Graham_FamilyTreeUser::from_user_id((int) $user_id);
            if ($person instanceof Graham_FamilyTreeUser) {
                $people[$person->get_id()] = $person;
            }
        }

        foreach ($people as $subject) {
            $subject_death = $subject->get_death_date();
            $subject_is_dead = $subject_death !== '' && strcmp($subject_death, $today) <= 0;

            // Own birthday, plus reminders to people who opted in.
            $birth = $subject->get_birth_date();
            if (!$subject_is_dead && $this->is_annual_date_today($birth, $today)) {
                $this->mail_user(
                    $subject,
                    'happy_birthday.php',
                    $this->prefixed('birthday_email_year'),
                    $year
                );
                $this->notify_others($people, $subject, 'birthdays', 'birthday_reminder.php', $this->prefixed('birthday_reminder_sent'), $today, $year);
            }

            // Own anniversary of the latest marriage, not on the wedding day itself.
            $marriage = $this->most_recent_marriage($subject);
            $marriage_year = $marriage ? (int) substr($marriage['date'], 0, 4) : 0;
            if (!$subject_is_dead && $marriage_year > 0 && $marriage_year < $year && $this->is_annual_date_today($marriage['date'], $today)) {
                $spouse = $marriage['spouse'];
                $spouse_death = $spouse instanceof Graham_FamilyTreeUser ? $spouse->get_death_date() : '';
                $spouse_is_dead = $spouse_death !== '' && strcmp($spouse_death, $today) <= 0;

                $this->mail_user(
                    $subject,
                    'happy_anniversary.php',
                    $this->prefixed('anniversary_email_year'),
                    $year,
                    $spouse instanceof Graham_FamilyTreeUser ? $spouse : null
                );

                // One reminder per couple: the partner with the lower user ID sends it.
                $spouse_id = $spouse instanceof Graham_FamilyTreeUser ? $spouse->get_id() : 0;
                if (!$spouse_is_dead && ($spouse_id < 1 || $subject->get_id() < $spouse_id)) {
                    $this->notify_others(
                        $people,
                        $subject,
                        'anniversaries',
                        'anniversary_reminder.php',
                        $this->prefixed('anniversary_reminder_sent'),
                        $today,
                        $year,
                        $spouse instanceof Graham_FamilyTreeUser ? $spouse : null
                    );
                }
            }

            // Anniversary of a death. No note is sent to the person who died.
            if ($subject_is_dead && $this->is_annual_date_today($subject_death, $today)) {
                $this->notify_others($people, $subject, 'remembrances', 'remembrance_reminder.php', $this->prefixed('remembrance_reminder_sent'), $today, $year);
            }
        }
    }

    /**
     * Clear the cron event and per-user send markers.
     */
    public function uninstall() {
        wp_clear_scheduled_hook($this->prefixed('send_date_notifications'));

        $user_ids = get_users(array(
            'fields' => 'ID',
            'number' => -1,
        ));
        foreach ($user_ids as $user_id) {
            delete_user_meta((int) $user_id, $this->prefixed('birthday_email_year'));
            delete_user_meta((int) $user_id, $this->prefixed('anniversary_email_year'));
            delete_user_meta((int) $user_id, $this->prefixed('birthday_reminder_sent'));
            delete_user_meta((int) $user_id, $this->prefixed('anniversary_reminder_sent'));
            delete_user_meta((int) $user_id, $this->prefixed('remembrance_reminder_sent'));
        }
    }

    /**
     * Whether a stored Y-m-d falls on today's month and day.
     *
     * February 29 is observed on February 28 in years that are not leap years.
     *
     * @param string $date  Stored Y-m-d, or empty.
     * @param string $today Site-local Y-m-d.
     * @return bool
     */
    private function is_annual_date_today($date, $today) {
        $date = (string) $date;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        // Reject impossible dates such as 1990-02-31.
        $parsed = DateTime::createFromFormat('Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            return false;
        }

        $month_day = substr($date, 5);
        $today_month_day = substr($today, 5);
        if ($month_day === '02-29') {
            $year = (int) substr($today, 0, 4);
            if (!checkdate(2, 29, $year)) {
                $month_day = '02-28';
            }
        }

        return $month_day === $today_month_day;
    }

    /**
     * Latest marriage for a person, with the spouse when that user still exists.
     *
     * @param Graham_FamilyTreeUser $person Person to inspect.
     * @return array{date:string,spouse:?Graham_FamilyTreeUser}|null
     */
    private function most_recent_marriage(Graham_FamilyTreeUser $person) {
        $latest_date = '';
        $latest_spouse_id = 0;
        foreach ($person->get_spouse_ids() as $spouse_id) {
            $married_on = $person->get_spouse_date($spouse_id);
            if ($married_on === '') {
                continue;
            }
            if ($latest_date === '' || strcmp($married_on, $latest_date) > 0) {
                $latest_date = $married_on;
                $latest_spouse_id = (int) $spouse_id;
            }
        }
        if ($latest_date === '') {
            return null;
        }

        $spouse = Graham_FamilyTreeUser::from_user_id($latest_spouse_id);
        return array(
            'date'   => $latest_date,
            'spouse' => $spouse instanceof Graham_FamilyTreeUser ? $spouse : null,
        );
    }

    /**
     * Email other living people about one subject's date, honoring each recipient's preference.
     *
     * @param array<int,Graham_FamilyTreeUser> $people    Everyone loaded for this run.
     * @param Graham_FamilyTreeUser            $subject   Person the date belongs to.
     * @param string                           $kind      birthdays|anniversaries|remembrances.
     * @param string                           $template  Email file name.
     * @param string                           $sent_key  User meta that records which notes were sent.
     * @param string                           $today     Site-local Y-m-d.
     * @param int                              $year      Current site year.
     * @param Graham_FamilyTreeUser|null       $spouse    Spouse named in an anniversary reminder.
     */
    private function notify_others(array $people, Graham_FamilyTreeUser $subject, $kind, $template, $sent_key, $today, $year, $spouse = null) {
        foreach ($people as $recipient) {
            if ($recipient->get_id() === $subject->get_id()) {
                continue;
            }

            // Do not mail accounts that already have a death date.
            $recipient_death = $recipient->get_death_date();
            if ($recipient_death !== '' && strcmp($recipient_death, $today) <= 0) {
                continue;
            }

            // Private profiles stay with people who can edit users.
            $visibility = $subject->get_visibility();
            if ($visibility === 'private' && !user_can($recipient->get_id(), 'edit_users')) {
                continue;
            }

            $preference = $recipient->get_email_preference($kind);
            if ($preference === 'none') {
                continue;
            }
            if ($preference === 'immediate' && !$recipient->is_immediate_family($subject)) {
                continue;
            }

            $this->mail_user(
                $recipient,
                $template,
                $sent_key,
                $year,
                $spouse,
                $subject
            );
        }
    }

    /**
     * Send one template email and remember that this year's copy was sent.
     *
     * Own notes store the year. Notes about someone else store year:their-id,
     * so several reminders can go out in the same year without repeating.
     *
     * @param Graham_FamilyTreeUser      $person         Recipient.
     * @param string                     $template       File name under emails/.
     * @param string                     $sent_meta_key  User meta storing what was already sent.
     * @param int                        $year           Current site year.
     * @param Graham_FamilyTreeUser|null $spouse         Spouse for anniversary templates.
     * @param Graham_FamilyTreeUser|null $subject_person Person the reminder is about.
     */
    private function mail_user(Graham_FamilyTreeUser $person, $template, $sent_meta_key, $year, $spouse = null, $subject_person = null) {
        $year = (int) $year;
        $subject_id = $subject_person instanceof Graham_FamilyTreeUser ? $subject_person->get_id() : 0;
        $token = $subject_id > 0 ? $year . ':' . $subject_id : (string) $year;

        // Skip when this exact note was already delivered this year.
        $already = get_user_meta($person->get_id(), $sent_meta_key, true);
        if ($subject_id > 0) {
            if (!is_array($already)) {
                $already = array();
            }
            $already = array_values(array_filter($already, function ($item) use ($year) {
                return strpos((string) $item, $year . ':') === 0;
            }));
            if (in_array($token, $already, true)) {
                return;
            }
        } elseif ((int) $already === $year) {
            return;
        }

        $email = sanitize_email($person->get_wp_user()->user_email);
        if ($email === '' || !is_email($email)) {
            return;
        }

        // Template returns subject and HTML message. Recipient, spouse, and subject are in scope.
        $email_data = require $this->get_base_dir() . 'features/notifications/emails/' . $template;
        if (!is_array($email_data) || empty($email_data['subject']) || empty($email_data['message'])) {
            return;
        }

        $sent = wp_mail(
            $email,
            $email_data['subject'],
            $email_data['message'],
            array('Content-Type: text/html; charset=UTF-8')
        );
        if (!$sent) {
            return;
        }

        if ($subject_id > 0) {
            $already[] = $token;
            update_user_meta($person->get_id(), $sent_meta_key, $already);
        } else {
            update_user_meta($person->get_id(), $sent_meta_key, $year);
        }
    }
}
