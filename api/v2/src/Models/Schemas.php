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
    schema: "AssignmentSummary",
    title: "Assignment summary",
    description: "An assignment (`assignment` row) as listed in a course: the settings a client needs to know how it is submitted and graded, without its description. The enumerated values are the API's own names for the columns the work module stores as numbers.",
    type: "object",
    required: ["id", "title", "assignment_type", "submission_type", "grading_type"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Assignment id; the `res_id` of a unit resource of type `work`", example: 57),
        new OA\Property(property: "title", type: "string", description: "Assignment title", example: "Essay 1: Market structures"),
        new OA\Property(
            property: "assignment_type",
            type: "string",
            enum: ["eclass", "turnitin"],
            description: "Whether the submission is checked for plagiarism through Turnitin",
            example: "eclass"
        ),
        new OA\Property(
            property: "submission_type",
            type: "string",
            enum: ["file", "text", "multiple_files"],
            description: "What a student submits: one file, online text, or several files",
            example: "file"
        ),
        new OA\Property(
            property: "grading_type",
            type: "string",
            enum: ["numeric", "scale", "rubric", "peer_review"],
            description: "How the submission is graded. Only `numeric` and `scale` may be graded through the API; the grade of a rubric, peer review or Turnitin assignment comes from elsewhere",
            example: "numeric"
        ),
        new OA\Property(property: "max_grade", type: "number", format: "float", description: "The highest grade this assignment takes", example: 10),
        new OA\Property(property: "group_submissions", type: "boolean", description: "Whether the assignment is submitted once per group rather than per student", example: false),
        new OA\Property(property: "deadline", type: "string", format: "date-time", nullable: true, description: "Submission deadline, or null when there is none", example: "2026-11-12T23:59:00+02:00")
    ]
)]
#[OA\Schema(
    schema: "AssignmentFile",
    title: "Assignment file",
    description: "A file attached to an assignment or submitted by a student, and the API path that streams it",
    type: "object",
    required: ["name"],
    properties: [
        new OA\Property(property: "n", type: "integer", description: "1-based position among the submission's files; absent on an assignment attachment", example: 1),
        new OA\Property(property: "name", type: "string", description: "File name as the student gave it", example: "essay.pdf"),
        new OA\Property(property: "size", type: "integer", nullable: true, description: "Size in bytes, read from the stored file; null when the file is missing from the disk", example: 284113),
        new OA\Property(property: "mime_type", type: "string", description: "MIME type, from the file name's extension", example: "application/pdf"),
        new OA\Property(property: "url", type: "string", description: "Path of the endpoint that streams this file", example: "/api/v2/courses/7/assignments/57/submissions/4182/files/1")
    ]
)]
#[OA\Schema(
    schema: "Assignment",
    title: "Assignment",
    description: "An assignment of a course, as the details endpoint returns it: the summary fields plus its description, its attachment and its language",
    allOf: [
        new OA\Schema(ref: "#/components/schemas/AssignmentSummary"),
        new OA\Schema(
            type: "object",
            required: ["id", "course_id"],
            properties: [
                new OA\Property(property: "course_id", type: "integer", description: "Course the assignment belongs to", example: 7),
                new OA\Property(property: "description", type: "string", nullable: true, description: "The assignment brief (HTML), as the teacher wrote it", example: "<p>Write 1500 words on…</p>"),
                new OA\Property(property: "language", type: "string", nullable: true, description: "The course language the assignment is written in", example: "el"),
                new OA\Property(
                    property: "max_files",
                    type: "integer",
                    nullable: true,
                    description: "Derived from `submission_type`, which the assignment table limits by no column of its own: 1 for a single file, 0 for online text, null for multiple files, which are unlimited",
                    example: 1
                ),
                new OA\Property(
                    property: "grading_scale",
                    type: "array",
                    nullable: true,
                    description: "The grading scale's options, when `grading_type` is `scale`; null otherwise",
                    items: new OA\Items(
                        type: "object",
                        properties: [
                            new OA\Property(property: "label", type: "string", example: "Excellent"),
                            new OA\Property(property: "value", type: "number", format: "float", example: 10)
                        ]
                    )
                ),
                new OA\Property(property: "late_submission", type: "boolean", description: "Whether submissions after the deadline are still accepted", example: true),
                new OA\Property(property: "file", nullable: true, description: "The teacher's attachment, or null when there is none", ref: "#/components/schemas/AssignmentFile"),
                new OA\Property(property: "submissions_url", type: "string", description: "Path of the endpoint listing this assignment's submissions", example: "/api/v2/courses/7/assignments/57/submissions")
            ]
        )
    ]
)]
#[OA\Schema(
    schema: "SubmissionUser",
    title: "Submission user",
    description: "The student a submission belongs to: `assignment_submit.uid`",
    type: "object",
    required: ["id"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "User id", example: 311),
        new OA\Property(property: "username", type: "string", nullable: true, description: "Username", example: "s1234"),
        new OA\Property(property: "first_name", type: "string", nullable: true, description: "Given name", example: "Maria"),
        new OA\Property(property: "last_name", type: "string", nullable: true, description: "Surname", example: "Papadopoulou")
    ]
)]
#[OA\Schema(
    schema: "SubmissionGroup",
    title: "Submission group",
    description: "The course group a group submission belongs to; null on an individual submission",
    type: "object",
    required: ["id", "name"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Group id", example: 42),
        new OA\Property(property: "name", type: "string", description: "Group name", example: "Project Team A")
    ]
)]
#[OA\Schema(
    schema: "Submission",
    title: "Assignment submission",
    description: "One submission of an assignment: one per student, or one per group when the assignment takes group submissions. A submission of several files is stored as one row per file; the response carries the first of those rows as `id` and lists every file under `files`. The grade and its comments are held on that first row.",
    type: "object",
    required: ["id", "assignment_id"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Id of the submission's first `assignment_submit` row", example: 4182),
        new OA\Property(property: "assignment_id", type: "integer", description: "Assignment the submission belongs to", example: 57),
        new OA\Property(property: "user", ref: "#/components/schemas/SubmissionUser"),
        new OA\Property(property: "group", nullable: true, ref: "#/components/schemas/SubmissionGroup"),
        new OA\Property(property: "submitted_at", type: "string", format: "date-time", description: "When it was submitted", example: "2026-11-10T21:14:03+02:00"),
        new OA\Property(property: "late", type: "boolean", description: "Whether it was submitted after the deadline; false when the assignment has none", example: false),
        new OA\Property(property: "text", type: "string", nullable: true, description: "The online text submitted (HTML), null when the assignment takes a file", example: "<p>My answer…</p>"),
        new OA\Property(property: "student_comment", type: "string", description: "The comment the student sent with the submission", example: ""),
        new OA\Property(
            property: "files",
            type: "array",
            description: "The submitted files in submission order; empty for an online text submission",
            items: new OA\Items(ref: "#/components/schemas/AssignmentFile")
        ),
        new OA\Property(property: "grade", type: "number", format: "float", nullable: true, description: "The grade given, null while ungraded", example: null),
        new OA\Property(property: "grade_comments", type: "string", nullable: true, description: "The teacher's comments on the submission (HTML)", example: "<p>Clear argument; cite sources in section 2.</p>"),
        new OA\Property(property: "graded_at", type: "string", format: "date", nullable: true, description: "Date the grade was given, null while ungraded", example: "2026-11-15")
    ]
)]
#[OA\Schema(
    schema: "Scorm",
    title: "SCORM package",
    description: "One SCORM learning path of a course. The `sco_id` is the identifier of the first item in the package's imsmanifest.xml, null when the manifest cannot be read.",
    type: "object",
    required: ["id", "name"],
    properties: [
        new OA\Property(property: "id", type: "integer", description: "Id of the learning path (`lp_learnPath.learnPath_id`)", example: 42),
        new OA\Property(property: "name", type: "string", description: "Name of the SCORM package", example: "Introduction to Algorithms"),
        new OA\Property(property: "summary", type: "string", nullable: true, description: "Description of the package", example: ""),
        new OA\Property(property: "order", type: "integer", description: "Sort order within the course (or within the unit, when listed by unit)", example: 1),
        new OA\Property(property: "sco_id", type: "string", nullable: true, description: "Identifier of the first SCO in the package manifest, null when the manifest cannot be read", example: "scorm1")
    ]
)]
#[OA\Schema(
    schema: "ScormTracking",
    title: "SCORM tracking (aggregated)",
    description: "One row per user and SCORM, aggregated over all attempts: the best attempt's score, the earliest start, the latest end and the summed duration. `group_id` is present only when the tracked user belongs to a course group (a single id, or an array when the user is in several), or when a `group_id` filter was given.",
    type: "object",
    required: ["user_id", "scorm_id", "attempts"],
    properties: [
        new OA\Property(property: "user_id", type: "integer", description: "Id of the tracked user", example: 789),
        new OA\Property(property: "scorm_id", type: "integer", description: "Id of the SCORM (learning path)", example: 42),
        new OA\Property(property: "sco_id", type: "string", nullable: true, description: "Identifier of the first SCO in the package manifest, null when the manifest cannot be read", example: "scorm1"),
        new OA\Property(property: "start_time", type: "string", format: "date-time", nullable: true, description: "Earliest start across attempts", example: "2025-09-01T10:00:00+03:00"),
        new OA\Property(property: "end_time", type: "string", format: "date-time", nullable: true, description: "Latest access across attempts", example: "2025-09-12T18:30:00+03:00"),
        new OA\Property(property: "duration", type: "string", description: "Summed duration across attempts, as H:MM:SS", example: "02:14:05"),
        new OA\Property(property: "attempts", type: "integer", description: "Number of attempts", example: 2),
        new OA\Property(property: "score", type: "number", format: "float", nullable: true, description: "Best attempt's progress score, null when no score is recorded", example: 85.5),
        new OA\Property(property: "status", type: "string", nullable: true, description: "Lesson status of the best attempt (e.g. completed, passed, failed, incomplete)", example: "completed"),
        new OA\Property(
            property: "group_id",
            description: "Course group of the tracked user: one id, or an array of ids when the user is in several groups",
            oneOf: [
                new OA\Schema(type: "integer"),
                new OA\Schema(type: "array", items: new OA\Items(type: "integer"))
            ],
            example: 7
        )
    ]
)]
#[OA\Schema(
    schema: "ScormTrackingAttempt",
    title: "SCORM tracking (per attempt)",
    description: "One row per attempt of one user on one SCORM, as in the aggregated `ScormTracking` but for a single attempt; `attempt` is its 1-based number and `duration` is the time spent on that attempt.",
    type: "object",
    required: ["user_id", "scorm_id", "attempt"],
    properties: [
        new OA\Property(property: "user_id", type: "integer", description: "Id of the tracked user", example: 789),
        new OA\Property(property: "scorm_id", type: "integer", description: "Id of the SCORM (learning path)", example: 42),
        new OA\Property(property: "sco_id", type: "string", nullable: true, description: "Identifier of the first SCO in the package manifest, null when the manifest cannot be read", example: "scorm1"),
        new OA\Property(property: "start_time", type: "string", format: "date-time", nullable: true, description: "When this attempt started", example: "2025-09-01T10:00:00+03:00"),
        new OA\Property(property: "end_time", type: "string", format: "date-time", nullable: true, description: "Last access of this attempt", example: "2025-09-01T11:14:05+03:00"),
        new OA\Property(property: "duration", type: "string", description: "Time spent on this attempt, as H:MM:SS", example: "01:14:05"),
        new OA\Property(property: "attempt", type: "integer", description: "1-based attempt number", example: 1),
        new OA\Property(property: "score", type: "number", format: "float", nullable: true, description: "This attempt's progress score, null when no score is recorded", example: 85.5),
        new OA\Property(property: "status", type: "string", nullable: true, description: "Lesson status of this attempt (e.g. completed, passed, failed, incomplete)", example: "completed"),
        new OA\Property(
            property: "group_id",
            description: "Course group of the tracked user: one id, or an array of ids when the user is in several groups",
            oneOf: [
                new OA\Schema(type: "integer"),
                new OA\Schema(type: "array", items: new OA\Items(type: "integer"))
            ],
            example: 7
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