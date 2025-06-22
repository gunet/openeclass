<?php

namespace OpenEclass\Api\Utils;

class InputValidator
{
    private array $errors = [];
    private array $data;
    
    public function __construct(array $data)
    {
        $this->data = $data;
    }
    
    public static function make(array $data): self
    {
        return new self($data);
    }
    
    public function required(string $field, string $message = null): self
    {
        if (!isset($this->data[$field]) || $this->isEmpty($this->data[$field])) {
            $this->errors[$field][] = $message ?? "The {$field} field is required";
        }
        return $this;
    }
    
    public function string(string $field, string $message = null): self
    {
        if (isset($this->data[$field]) && !is_string($this->data[$field])) {
            $this->errors[$field][] = $message ?? "The {$field} field must be a string";
        }
        return $this;
    }
    
    public function integer(string $field, string $message = null): self
    {
        if (isset($this->data[$field]) && !is_int($this->data[$field]) && !ctype_digit($this->data[$field])) {
            $this->errors[$field][] = $message ?? "The {$field} field must be an integer";
        }
        return $this;
    }
    
    public function email(string $field, string $message = null): self
    {
        if (isset($this->data[$field]) && !filter_var($this->data[$field], FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field][] = $message ?? "The {$field} field must be a valid email address";
        }
        return $this;
    }
    
    public function min(string $field, int $min, string $message = null): self
    {
        if (isset($this->data[$field])) {
            $value = $this->data[$field];
            $length = is_string($value) ? strlen($value) : (is_numeric($value) ? $value : 0);
            
            if ($length < $min) {
                $this->errors[$field][] = $message ?? "The {$field} field must be at least {$min} characters";
            }
        }
        return $this;
    }
    
    public function max(string $field, int $max, string $message = null): self
    {
        if (isset($this->data[$field])) {
            $value = $this->data[$field];
            $length = is_string($value) ? strlen($value) : (is_numeric($value) ? $value : 0);
            
            if ($length > $max) {
                $this->errors[$field][] = $message ?? "The {$field} field must not exceed {$max} characters";
            }
        }
        return $this;
    }
    
    public function in(string $field, array $values, string $message = null): self
    {
        if (isset($this->data[$field]) && !in_array($this->data[$field], $values, true)) {
            $validValues = implode(', ', $values);
            $this->errors[$field][] = $message ?? "The {$field} field must be one of: {$validValues}";
        }
        return $this;
    }
    
    public function regex(string $field, string $pattern, string $message = null): self
    {
        if (isset($this->data[$field]) && !preg_match($pattern, $this->data[$field])) {
            $this->errors[$field][] = $message ?? "The {$field} field format is invalid";
        }
        return $this;
    }
    
    public function sanitize(string $field): self
    {
        if (isset($this->data[$field]) && is_string($this->data[$field])) {
            $this->data[$field] = htmlspecialchars(trim($this->data[$field]), ENT_QUOTES, 'UTF-8');
        }
        return $this;
    }
    
    public function fails(): bool
    {
        return !empty($this->errors);
    }
    
    public function passes(): bool
    {
        return empty($this->errors);
    }
    
    public function getErrors(): array
    {
        return $this->errors;
    }
    
    public function getValidatedData(): array
    {
        return $this->data;
    }
    
    private function isEmpty($value): bool
    {
        return $value === null || $value === '' || (is_array($value) && empty($value));
    }
}