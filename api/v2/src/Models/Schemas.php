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
        new OA\Property(property: "code", type: "string", nullable: true, description: "Department code", example: "CS"),
        new OA\Property(property: "name", type: "string", description: "Department name", example: "Computer Science Department"),
        new OA\Property(property: "description", type: "string", description: "Department description", example: "School of Sciences"),
        new OA\Property(property: "parent_id", type: "integer", nullable: true, description: "ID of the parent node, null for roots", example: 1),
        new OA\Property(property: "allow_course", type: "boolean", description: "Whether the node may host courses", example: true),
        new OA\Property(property: "allow_user", type: "boolean", description: "Whether users may register under the node", example: true),
        new OA\Property(property: "visible", type: "integer", description: "Node visibility: 2 = open (NODE_OPEN), 1 = subscribed users only (NODE_SUBSCRIBED), 0 = closed (NODE_CLOSED)", example: 2),
        new OA\Property(property: "order_priority", type: "integer", nullable: true, description: "Special ordering among siblings; higher values are listed first", example: null),
        new OA\Property(property: "course_count", type: "integer", description: "Number of courses attached to the node", example: 12)
    ]
)]
#[OA\Schema(
    schema: "DepartmentSummary",
    title: "Department summary",
    description: "A hierarchy node reduced to its identity, as listed in a department's ancestors and children",
    type: "object",
    properties: [
        new OA\Property(property: "id", type: "integer", example: 2),
        new OA\Property(property: "code", type: "string", nullable: true, example: "SCI"),
        new OA\Property(property: "name", type: "string", example: "School of Sciences")
    ]
)]
#[OA\Schema(
    schema: "DepartmentDetail",
    title: "Department detail",
    description: "A department with its ancestor path and direct children",
    allOf: [
        new OA\Schema(ref: "#/components/schemas/Department"),
        new OA\Schema(
            type: "object",
            properties: [
                new OA\Property(property: "ancestors", type: "array", description: "Path from the root down to, and excluding, the node", items: new OA\Items(ref: "#/components/schemas/DepartmentSummary")),
                new OA\Property(property: "children", type: "array", description: "Direct children in tree order", items: new OA\Items(ref: "#/components/schemas/DepartmentSummary"))
            ]
        )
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
    schema: "Unit",
    title: "Course Unit",
    description: "A learning unit (course_units row) belonging to a course",
    type: "object",
    required: ["id", "title"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Unique unit identifier", example: 42),
        new OA\Property(property: "title", type: "string", description: "Unit title", example: "Week 1: Introduction"),
        new OA\Property(property: "comments", type: "string", description: "Unit description / comments (HTML)", example: "<p>Reading and exercises for the first week.</p>"),
        new OA\Property(property: "start_week", type: "string", format: "date", nullable: true, description: "Date the unit becomes available (null = always)", example: "2024-10-01"),
        new OA\Property(property: "finish_week", type: "string", format: "date", nullable: true, description: "Date the unit stops being highlighted (null = none)", example: "2024-10-07"),
        new OA\Property(property: "visible", type: "boolean", description: "Whether the unit is visible to students", example: true),
        new OA\Property(property: "public", type: "boolean", description: "Whether the unit is public", example: false),
        new OA\Property(property: "order", type: "integer", description: "Display order of the unit within the course", example: 1),
        new OA\Property(
            property: "assignment",
            type: "string",
            enum: ["all", "specific_users", "specific_groups"],
            description: "Who the unit is assigned to: all enrolled users, specific users, or members of specific groups",
            example: "all"
        ),
        new OA\Property(
            property: "tags",
            type: "array",
            items: new OA\Items(type: "string"),
            description: "Tags/labels attached to the unit (empty array when none)",
            example: ["homework", "week-1"]
        )
    ]
)]
#[OA\Schema(
    schema: "UnitResource",
    title: "Unit Resource",
    description: "A resource (unit_resources row) placed inside a unit, referencing an item from a course subsystem",
    type: "object",
    required: ["id", "type"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Unit resource id", example: 501),
        new OA\Property(property: "type", type: "string", description: "Resource type", enum: ["doc", "exercise", "work"], example: "doc"),
        new OA\Property(property: "title", type: "string", description: "Resource title", example: "Lecture 1 slides"),
        new OA\Property(property: "comments", type: "string", description: "Resource description/comments", example: ""),
        new OA\Property(property: "visible", type: "boolean", description: "Whether the resource is visible", example: true),
        new OA\Property(property: "order", type: "integer", description: "Display order within the unit", example: 3),
        new OA\Property(property: "res_id", type: "integer", description: "Id of the source item in its subsystem (document/exercise/assignment id)", example: 77)
    ]
)]
#[OA\Schema(
    schema: "Group",
    title: "Course Group",
    description: "A student group (`group` row) belonging to a course",
    type: "object",
    required: ["id", "name", "course_id"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Unique group identifier", example: 42),
        new OA\Property(property: "course_id", type: "integer", description: "Course the group belongs to", example: 123),
        new OA\Property(property: "name", type: "string", description: "Group name", example: "Project Team A"),
        new OA\Property(property: "description", type: "string", description: "Group description (may be empty)", example: ""),
        new OA\Property(property: "max_members", type: "integer", description: "Maximum number of members; 0 means unlimited", example: 8),
        new OA\Property(property: "visible", type: "boolean", description: "Whether the group is visible to students", example: true),
        new OA\Property(property: "member_count", type: "integer", description: "Number of members", example: 5),
        new OA\Property(
            property: "members",
            type: "array",
            description: "The group's members, tutors first; included by the group details endpoint only",
            items: new OA\Items(
                type: "object",
                properties: [
                    new OA\Property(property: "id", type: "integer", description: "User ID", example: 789),
                    new OA\Property(property: "username", type: "string", example: "student123"),
                    new OA\Property(property: "first_name", type: "string", example: "John"),
                    new OA\Property(property: "last_name", type: "string", example: "Doe"),
                    new OA\Property(property: "is_tutor", type: "boolean", description: "Whether the member is the group's tutor", example: false)
                ]
            )
        )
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