<?php

namespace App\Enums;

enum Role: string
{
    case President = 'president';
    case ExtensionDirector = 'extension_director';
    case DepartmentUploader = 'department_uploader';
    case CampusDirector = 'campus_director';

    public function label(): string
    {
        return config("extrack.role_labels.{$this->value}") ?? match ($this) {
            self::President => 'University President',
            self::ExtensionDirector => 'Extension Director',
            self::DepartmentUploader => 'Department Uploader',
            self::CampusDirector => 'Campus Director',
        };
    }
}
