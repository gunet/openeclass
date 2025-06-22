<?php

namespace OpenEclass\Api\Models;

use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: "Course",
    title: "Course",
    description: "Course model",
    type: "object",
    required: ["id", "code", "title"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Unique course identifier", example: 123),
        new OA\Property(property: "code", type: "string", description: "Course code (internal)", example: "CS101"),
        new OA\Property(property: "title", type: "string", description: "Course title", example: "Introduction to Computer Science"),
        new OA\Property(property: "description", type: "string", description: "Course description", example: "This course introduces fundamental concepts..."),
        new OA\Property(property: "public_code", type: "string", description: "Public course code", example: "CS101-2024"),
        new OA\Property(property: "department", ref: "#/components/schemas/Department"),
        new OA\Property(property: "visibility", type: "string", enum: ["closed", "registration", "open", "inactive"], description: "Course visibility level", example: "registration"),
        new OA\Property(property: "language", type: "string", description: "Course language code", example: "en"),
        new OA\Property(property: "created_at", type: "string", format: "date-time", description: "Course creation timestamp", example: "2024-01-15T10:30:00Z"),
        new OA\Property(property: "view_type", type: "string", description: "Course view type", example: "units"),
        new OA\Property(property: "has_password", type: "boolean", description: "Whether course requires password", example: false)
    ]
)]
#[OA\Schema(
    schema: "User",
    title: "User",
    description: "User model",
    type: "object",
    required: ["id", "username"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Unique user identifier", example: 789),
        new OA\Property(property: "username", type: "string", description: "User's username", example: "student123"),
        new OA\Property(property: "first_name", type: "string", description: "User's first name", example: "John"),
        new OA\Property(property: "last_name", type: "string", description: "User's last name", example: "Doe"),
        new OA\Property(property: "email", type: "string", format: "email", description: "User's email address", example: "john.doe@university.edu"),
        new OA\Property(property: "student_id", type: "string", description: "Student identification number", example: "2024001"),
        new OA\Property(property: "registered_at", type: "string", format: "date-time", description: "User registration timestamp", example: "2022-09-01T10:00:00Z"),
        new OA\Property(property: "last_login", type: "string", format: "date-time", description: "Last login timestamp", example: "2024-01-21T08:30:00Z")
    ]
)]
#[OA\Schema(
    schema: "Department",
    title: "Department",
    description: "Department/hierarchy model",
    type: "object",
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Department ID", example: 5),
        new OA\Property(property: "name", type: "string", description: "Department name", example: "Computer Science Department")
    ]
)]
#[OA\Schema(
    schema: "Pagination",
    title: "Pagination",
    description: "Pagination information",
    type: "object",
    properties: [
        new OA\Property(property: "current_page", type: "integer", description: "Current page number", example: 1),
        new OA\Property(property: "total_pages", type: "integer", description: "Total number of pages", example: 5),
        new OA\Property(property: "total_results", type: "integer", description: "Total number of results", example: 127),
        new OA\Property(property: "per_page", type: "integer", description: "Results per page", example: 25)
    ]
)]
#[OA\Schema(
    schema: "Meta",
    title: "Meta Information",
    description: "Response metadata",
    type: "object",
    properties: [
        new OA\Property(property: "version", type: "string", description: "API version", example: "2.0"),
        new OA\Property(property: "generated_at", type: "string", format: "date-time", description: "Response generation timestamp", example: "2024-01-21T12:00:00Z")
    ]
)]
class Schemas
{
    // This class is just a container for OpenAPI schema annotations
}