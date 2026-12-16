<?php
declare(strict_types=1);

/** Validate saved-record fields; this grants no authority to dispatch messages. */
final class ScheduledNotificationInput
{
    public static function validate(array $input): array
    {
        $values=[];
        foreach (['type','recipient','subject','message','scheduled_for','template_type'] as $field) {
            $default=$field==='template_type'?'scheduled_notification':'';
            $value=$input[$field]??$default;
            if (!is_string($value) || !preg_match('//u',$value) || str_contains($value,"\0")) {
                throw new InvalidArgumentException('Schedule fields must contain valid text.');
            }
            $values[$field]=trim($value);
        }
        $values['type']=strtolower($values['type']);
        $type=$values['type'];$to=$values['recipient'];
        if (!in_array($type,['email','sms'],true) || $to==='' || $values['message']==='' || $values['scheduled_for']==='') {
            throw new InvalidArgumentException('Type, recipient, message, and scheduled time are required.');
        }
        if (strlen($to)>255 || preg_match('/[\x00-\x20\x7f]/',$to)) {
            throw new InvalidArgumentException('Enter one valid recipient.');
        }
        if ($type==='email' && filter_var($to,FILTER_VALIDATE_EMAIL)===false) {
            throw new InvalidArgumentException('Enter one valid email address.');
        }
        // Accept the existing Philippine local format or an international E.164 number.
        // This is format validation only; it neither verifies ownership nor enables SMS.
        if ($type==='sms' && !preg_match('/^(?:09[0-9]{9}|\+[1-9][0-9]{7,14})$/D',$to)) {
            throw new InvalidArgumentException('Enter a valid mobile number.');
        }
        if ($type==='email' && $values['subject']==='') {
            throw new InvalidArgumentException('Email subject is required.');
        }
        if (strlen($values['subject'])>998 || preg_match('/[\r\n\x7f]/',$values['subject'])) {
            throw new InvalidArgumentException('Email subject must be a single line of at most 998 bytes.');
        }
        if (strlen($values['message'])>65535) {
            throw new InvalidArgumentException('Message must contain at most 65535 UTF-8 bytes.');
        }
        if (strlen($values['template_type'])>100 || ($values['template_type']!==''
            && !preg_match('/^[A-Za-z0-9_.-]+$/D',$values['template_type']))) {
            throw new InvalidArgumentException('Invalid notification template identifier.');
        }
        return $values;
    }
}
