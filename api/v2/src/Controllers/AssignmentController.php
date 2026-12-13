<?php

/*
 *  ========================================================================
 *  * Open eClass
 *  * E-learning and Course Management System
 *  * ========================================================================
 *  * Copyright 2003-2024, Greek Universities Network - GUnet
 *  *
 *  * Open eClass is an open platform distributed in the hope that it will
 *  * be useful (without any warranty), under the terms of the GNU (General
 *  * Public License) as published by the Free Software Foundation.
 *  * The full license can be read in "/info/license/license_gpl.txt".
 *  *
 *  * Contact address: GUnet Asynchronous eLearning Group
 *  *                  e-mail: info@openeclass.org
 *  * ========================================================================
 *
 */

/**
 * @file src/Controllers/AssignmentController.php
 * @brief API v2 assignments (the work module) and their submissions.
 *
 * The two tables behind the assignments tool carry more than the API shows:
 *
 *   assignment         one row per assignment. Its numeric settings -- what a
 *                      student submits (submission_type), how it is graded
 *                      (grading_type), whether Turnitin checks it
 *                      (assignment_type) -- are answered here under the names
 *                      the proposal gives them: file / text / multiple_files,
 *                      numeric / scale / rubric / peer_review, eclass / turnitin.
 *   assignment_submit  one row per *file*, not per submission. A submission of
 *                      several files is several rows sharing uid, group_id and
 *                      assignment_id; the grade, the teacher's comments and the
 *                      submission date live on the first of them, the rest carry
 *                      the files alone. Every submission endpoint therefore
 *                      works on a submission -- the set of rows of one
 *                      (assignment_id, uid, group_id) -- and reports its first
 *                      row's id, which is what the listing hands out.
 *
 * Visibility follows the assignments tool (modules/work/functions.php,
 * display_assignments()): course teachers, editors, admins and service tokens
 * see every assignment of the course, active or not; everyone else sees only
 * the active ones targeted at them, through assignment_to_specific, either
 * directly or through one of their groups in the course.
 *
 * Submissions are the teachers' view -- names, files, texts and grades of the
 * whole course -- so they are for course teachers and editors, admins and
 * service tokens holding submissions:read. Students are not served here; the
 * work module's own pages remain theirs.
 *
 * Grading through PUT .../grade writes what the work module's grade form
 * (submit_grade_comments()) writes: the grade and its comments on the
 * submission's first row, the gradebook entry of every member of a group
 * submission, the course log entry, and -- on request -- the e-mail the form
 * sends to the student. An assignment graded by its rubric, by peer review or
 * by Turnitin cannot be graded here at all: its grade is computed from
 * criterion choices, from the reviewers' grades, or sent back by Turnitin over
 * LTI, and an API write would be overwritten or would overwrite them.
 */

namespace OpenEclass\Api\Controllers;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use OpenEclass\Api\Models\ErrorResponse;
use OpenEclass\Api\Services\CourseLimit;
use OpenEclass\Api\Services\ServiceAccounts;
use OpenEclass\Api\Version;
use OpenApi\Attributes as OA;

class AssignmentController
{
    /**
     * Course codes read during this request, by course id. Every file of every
     * submission needs the code to resolve its stored path, and it is the same
     * course throughout one request.
     *
     * @var array<int, string>
     */
    private array $courseCodes = [];

    /** Default page size of the two listings. */
    private const DEFAULT_LIMIT = 20;

    /** Largest page size either listing accepts. */
    private const MAX_LIMIT = 100;

    /** assignment.submission_type: one file. */
    private const SUBMISSION_FILE = 0;

    /** assignment.submission_type: online text. */
    private const SUBMISSION_TEXT = 1;

    /** assignment.submission_type: several files, one row each. */
    private const SUBMISSION_MULTIPLE_FILES = 2;

    /** assignment.submission_type => the API's name for it. */
    private const SUBMISSION_TYPES = [
        self::SUBMISSION_FILE => 'file',
        self::SUBMISSION_TEXT => 'text',
        self::SUBMISSION_MULTIPLE_FILES => 'multiple_files',
    ];

    /** assignment.assignment_type => the API's name for it. */
    private const ASSIGNMENT_TYPES = [
        ASSIGNMENT_TYPE_ECLASS => 'eclass',
        ASSIGNMENT_TYPE_TURNITIN => 'turnitin',
    ];

    /** assignment.grading_type => the API's name for it. */
    private const GRADING_TYPES = [
        ASSIGNMENT_STANDARD_GRADE => 'numeric',
        ASSIGNMENT_SCALING_GRADE => 'scale',
        ASSIGNMENT_RUBRIC_GRADE => 'rubric',
        ASSIGNMENT_PEER_REVIEW_GRADE => 'peer_review',
    ];

    /**
     * The grading types whose grade does not come from the teacher: a rubric's
     * is computed from the criterion choices, a peer review's from the
     * reviewers' grades. Grading them through the API is refused.
     */
    private const UNGRADABLE_GRADING_TYPES = [
        ASSIGNMENT_RUBRIC_GRADE,
        ASSIGNMENT_PEER_REVIEW_GRADE,
    ];

    /**
     * The date grade_submission_date holds before anything was graded. Its
     * column default, read back as "never graded" rather than as the year 1000.
     */
    private const NEVER_GRADED = '1000-10-10';

    /** Fields PUT .../grade accepts. */
    private const GRADE_FIELDS = ['grade', 'grade_comments', 'notify'];

    // ---------------------------------------------------------------- reads

    #[OA\Get(
        path: "/courses/{id}/assignments",
        summary: "List course assignments",
        description: "Retrieve the assignments of a course, paginated and ordered by deadline: the "
            . "ones with a deadline first, earliest first, then those without one. "
            . "Course teachers, editors, admins and service tokens receive every assignment of the "
            . "course; anyone else receives only the active assignments targeted at them, either "
            . "directly or through one of their groups in the course -- the same list the "
            . "assignments tool shows a student.",
        operationId: "listCourseAssignments",
        tags: ["Assignments"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the assignments belong to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 7)
            ),
            new OA\Parameter(
                name: "page",
                in: "query",
                description: "Page number",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, default: 1)
            ),
            new OA\Parameter(
                name: "limit",
                in: "query",
                description: "Assignments per page",
                required: false,
                schema: new OA\Schema(type: "integer", minimum: 1, maximum: self::MAX_LIMIT, default: self::DEFAULT_LIMIT)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the assignment list",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/AssignmentSummary")
                        ),
                        new OA\Property(property: "pagination", ref: "#/components/schemas/Pagination"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(response: 403, description: "Access denied to this course", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course not found (or inactive)", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Assignment listing failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["assignments:read"]]]
    )]
    public function list(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $user = $request->getAttribute('user');

        try {
            $course = $this->activeCourse($courseId);
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            if (!$this->hasAccessToCourse($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course'));
            }

            [$where, $params] = $this->visibilityCondition($user, $courseId);
            [$page, $limit] = $this->paging($request->getQueryParams());

            $counts = $this->row("SELECT COUNT(*) AS count FROM assignment a WHERE $where", ...$params);
            $total = (int) ($counts->count ?? 0);

            $assignments = \Database::get()->queryArray(
                "SELECT a.* FROM assignment a
                  WHERE $where
                  ORDER BY (a.deadline IS NULL), a.deadline, a.id
                  LIMIT ?d OFFSET ?d",
                ...array_merge($params, [$limit, ($page - 1) * $limit])
            );

            $responseData = [
                'data' => array_map([$this, 'formatAssignmentSummary'], $assignments ?: []),
                'pagination' => $this->pagination($page, $limit, $total),
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 assignment listing failed (course ' . $courseId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve assignments'));
        }
    }

    #[OA\Get(
        path: "/courses/{id}/assignments/{assignment_id}",
        summary: "Get assignment details",
        description: "Retrieve one assignment of a course: its brief, what a student submits, how it "
            . "is graded, its deadline and the teacher's attachment. The id is the `res_id` of a unit "
            . "resource of type `work`. `max_files` is derived from `submission_type` (1 for a single "
            . "file, 0 for online text, null for multiple files, which are unlimited), and "
            . "`grading_scale` is filled in only when `grading_type` is `scale`.",
        operationId: "getCourseAssignment",
        tags: ["Assignments"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the assignment belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 7)
            ),
            new OA\Parameter(
                name: "assignment_id",
                in: "path",
                description: "Assignment ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 57)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the assignment",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Assignment"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(response: 403, description: "Access denied to this course or assignment", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course or assignment not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Assignment retrieval failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["assignments:read"]]]
    )]
    public function show(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $assignmentId = (int)$args['assignment_id'];
        $user = $request->getAttribute('user');

        try {
            $course = $this->activeCourse($courseId);
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            if (!$this->hasAccessToCourse($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course'));
            }

            $assignment = $this->courseAssignment($assignmentId, $courseId);
            if (!$assignment) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment', $assignmentId));
            }

            // The same visibility rule as the listing, so an assignment a student
            // cannot see in the list cannot be read by its id either.
            if (!$this->isVisibleTo($assignment, $user, $courseId)) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment', $assignmentId));
            }

            $responseData = [
                'data' => $this->formatAssignment($assignment, $course),
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 assignment retrieval failed (course ' . $courseId . ', assignment ' . $assignmentId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve assignment'));
        }
    }

    #[OA\Get(
        path: "/courses/{id}/assignments/{assignment_id}/file",
        summary: "Download the assignment attachment",
        description: "Stream the file the teacher attached to the assignment, as an attachment. "
            . "Answers 404 when the assignment carries no attachment, or when the file is no longer "
            . "on the disk. An assignment protected by a password is refused for everyone but the "
            . "course's teachers and editors: an API token has no way to unlock it.",
        operationId: "getCourseAssignmentFile",
        tags: ["Assignments"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the assignment belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 7)
            ),
            new OA\Parameter(
                name: "assignment_id",
                in: "path",
                description: "Assignment ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 57)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "The attachment",
                headers: [
                    new OA\Header(header: "Content-Type", description: "Type of the file", schema: new OA\Schema(type: "string")),
                    new OA\Header(header: "Content-Disposition", description: "Always attachment, with the file name", schema: new OA\Schema(type: "string"))
                ],
                content: new OA\MediaType(mediaType: "application/octet-stream")
            ),
            new OA\Response(response: 403, description: "Access denied to this course or assignment", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course, assignment or attachment not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Download failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["assignments:read"]]]
    )]
    public function file(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $assignmentId = (int)$args['assignment_id'];
        $user = $request->getAttribute('user');

        try {
            $course = $this->activeCourse($courseId);
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            if (!$this->hasAccessToCourse($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Access denied to this course'));
            }

            $assignment = $this->courseAssignment($assignmentId, $courseId);
            if (!$assignment) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment', $assignmentId));
            }

            if (!$this->isVisibleTo($assignment, $user, $courseId)) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment', $assignmentId));
            }

            if ((string) $assignment->password_lock !== '' && !$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('This assignment is protected by a password'));
            }

            $path = trim((string) $assignment->file_path);
            if ($path === '' || (string) $assignment->file_name === '') {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment attachment', $assignmentId));
            }

            // The attachment sits in the course's work/admin_files/ directory,
            // under the assignment's secret sub-directory, exactly as the work
            // module reads it (modules/work/functions.php, send_file()).
            $stored = $this->workPath((string) $course->code) . '/admin_files/' . $path;

            // The row names an attachment that may have been taken off the disk.
            if (!is_file($stored) || !is_readable($stored)) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment attachment', $assignmentId));
            }

            return $this->streamFile($response, $stored, (string) $assignment->file_name);

        } catch (\Throwable $e) {
            error_log('API v2 assignment attachment failed (course ' . $courseId . ', assignment ' . $assignmentId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve the assignment attachment'));
        }
    }

    // --------------------------------------------------------- submissions

    #[OA\Get(
        path: "/courses/{id}/assignments/{assignment_id}/submissions",
        summary: "List assignment submissions",
        description: "Retrieve the submissions of an assignment. One item per submission: "
            . "per student, or per group when the assignment takes group submissions. A submission of "
            . "several files is one item listing every file, not one item per file. For course "
            . "teachers and editors, admins and service tokens only.",
        operationId: "listAssignmentSubmissions",
        tags: ["Submissions"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the assignment belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 7)
            ),
            new OA\Parameter(
                name: "assignment_id",
                in: "path",
                description: "Assignment ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 57)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the submission list",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: "data",
                            type: "array",
                            items: new OA\Items(ref: "#/components/schemas/Submission")
                        ),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(response: 403, description: "Access denied - teaching rights required for this course", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course or assignment not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Submission listing failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["submissions:read"]]]
    )]
    public function listSubmissions(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $assignmentId = (int)$args['assignment_id'];
        $user = $request->getAttribute('user');

        try {
            $course = $this->activeCourse($courseId);
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Teaching rights required for this course'));
            }

            $assignment = $this->courseAssignment($assignmentId, $courseId);
            if (!$assignment) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment', $assignmentId));
            }

            $submissions = $this->row(
                "SELECT COUNT(*) AS count
                   FROM (SELECT uid, group_id FROM assignment_submit
                          WHERE assignment_id = ?d GROUP BY uid, group_id) AS submissions",
                $assignmentId
            );
            $total = (int) ($submissions->count ?? 0);

            // One row per submission: the first row of each (uid, group_id), which
            // is the row holding the grade and the comments. The files of every
            // submission on the page are read in a second query, not one each.
            $rows = \Database::get()->queryArray(
                "SELECT s.id, s.uid, s.assignment_id, s.submission_date, s.submission_text, s.comments,
                        s.grade, s.grade_comments, s.grade_submission_date, s.group_id,
                        u.username, u.givenname, u.surname, g.name AS group_name
                   FROM assignment_submit s
                   JOIN (SELECT MIN(id) AS id FROM assignment_submit
                          WHERE assignment_id = ?d GROUP BY uid, group_id) AS first_row
                     ON first_row.id = s.id
                   LEFT JOIN user u ON u.id = s.uid
                   LEFT JOIN `group` g ON g.id = s.group_id
                  ORDER BY s.submission_date, u.surname, u.givenname, s.uid, s.id",
                $assignmentId,
            );

            $rows = $rows ?: [];
            $files = $this->filesOfSubmissions($assignmentId, $rows);

            $data = [];
            foreach ($rows as $row) {
                $data[] = $this->formatSubmission($row, $assignment, $files[$this->submissionKey($row)] ?? []);
            }

            $responseData = [
                'data' => $data,
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 submission listing failed (course ' . $courseId . ', assignment ' . $assignmentId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve submissions'));
        }
    }

    #[OA\Get(
        path: "/courses/{id}/assignments/{assignment_id}/submissions/{submission_id}",
        summary: "Get submission details",
        description: "Retrieve one submission of an assignment, with the student or group it belongs "
            . "to, its text, its files and its grade. `submission_id` is the `id` the listing hands "
            . "out, the first `assignment_submit` row of the submission; the id of one of its other "
            . "file rows is accepted too and resolves to the same submission.",
        operationId: "getAssignmentSubmission",
        tags: ["Submissions"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the assignment belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 7)
            ),
            new OA\Parameter(
                name: "assignment_id",
                in: "path",
                description: "Assignment ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 57)
            ),
            new OA\Parameter(
                name: "submission_id",
                in: "path",
                description: "Submission ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 4182)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "Successful response with the submission",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Submission"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(response: 403, description: "Access denied - teaching rights required for this course", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course, assignment or submission not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Submission retrieval failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["submissions:read"]]]
    )]
    public function showSubmission(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $assignmentId = (int)$args['assignment_id'];
        $submissionId = (int)$args['submission_id'];
        $user = $request->getAttribute('user');

        try {
            $course = $this->activeCourse($courseId);
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Teaching rights required for this course'));
            }

            $assignment = $this->courseAssignment($assignmentId, $courseId);
            if (!$assignment) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment', $assignmentId));
            }

            $row = $this->submissionRow($assignmentId, $submissionId);
            if (!$row) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Submission', $submissionId));
            }

            $responseData = [
                'data' => $this->formatSubmission($row, $assignment, $this->filesOfSubmission($assignmentId, $row)),
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 submission retrieval failed (course ' . $courseId . ', submission ' . $submissionId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve submission'));
        }
    }

    #[OA\Get(
        path: "/courses/{id}/assignments/{assignment_id}/submissions/{submission_id}/files/{n}",
        summary: "Download a submitted file",
        description: "Stream one of the files of a submission, as an attachment. `n` is the 1-based "
            . "position of the file in the submission's `files` list, in submission order.",
        operationId: "getAssignmentSubmissionFile",
        tags: ["Submissions"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the assignment belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 7)
            ),
            new OA\Parameter(
                name: "assignment_id",
                in: "path",
                description: "Assignment ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 57)
            ),
            new OA\Parameter(
                name: "submission_id",
                in: "path",
                description: "Submission ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 4182)
            ),
            new OA\Parameter(
                name: "n",
                in: "path",
                description: "Position of the file among the submission's files, starting at 1",
                required: true,
                schema: new OA\Schema(type: "integer", minimum: 1, example: 1)
            )
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "The submitted file",
                headers: [
                    new OA\Header(header: "Content-Type", description: "Type of the file", schema: new OA\Schema(type: "string")),
                    new OA\Header(header: "Content-Disposition", description: "Always attachment, with the file name", schema: new OA\Schema(type: "string"))
                ],
                content: new OA\MediaType(mediaType: "application/octet-stream")
            ),
            new OA\Response(response: 403, description: "Access denied - teaching rights required for this course", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course, assignment, submission or file not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Download failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["submissions:read"]]]
    )]
    public function submissionFile(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $assignmentId = (int)$args['assignment_id'];
        $submissionId = (int)$args['submission_id'];
        $position = (int)$args['n'];
        $user = $request->getAttribute('user');

        try {
            $course = $this->activeCourse($courseId);
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Teaching rights required for this course'));
            }

            $assignment = $this->courseAssignment($assignmentId, $courseId);
            if (!$assignment) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment', $assignmentId));
            }

            $row = $this->submissionRow($assignmentId, $submissionId);
            if (!$row) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Submission', $submissionId));
            }

            $files = $this->filesOfSubmissions($assignmentId, [$row]);
            if (!isset($files[$this->submissionKey($row)][$position - 1])) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Submitted file', $position));
            }

            $file = $files[$this->submissionKey($row)][$position - 1];

            // A submission's rows store the path relative to the course's work/
            // directory, secret sub-directory included (modules/work/functions.php,
            // send_file()).
            $stored = $this->workPath((string) $course->code) . '/' . trim((string) $file->file_path);

            // The row is there but the file may have been taken off the disk.
            if (!is_file($stored) || !is_readable($stored)) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Submitted file', $position));
            }

            return $this->streamFile($response, $stored, (string) $file->file_name);

        } catch (\Throwable $e) {
            error_log('API v2 submission file failed (course ' . $courseId . ', submission ' . $submissionId . ', file ' . $position . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to retrieve the submitted file'));
        }
    }

    // ------------------------------------------------------------- grading

    #[OA\Put(
        path: "/courses/{id}/assignments/{assignment_id}/submissions/{submission_id}/grade",
        summary: "Grade a submission",
        description: "Grade one submission, with the same effects grading it in the assignments tool "
            . "has: the grade and its comments are stored on the submission, the gradebook entry of "
            . "every member of a group submission is updated, the course log records the grade, and "
            . "`notify` sends the student the e-mail the tool sends. `grade` must be a number between "
            . "0 and the assignment's `max_grade` -- one of the grading scale's values when "
            . "`grading_type` is `scale`; send `null` to take a grade back. An assignment graded by "
            . "its rubric, by peer review or through Turnitin is refused: its grade comes from "
            . "elsewhere and would be overwritten.",
        operationId: "gradeAssignmentSubmission",
        tags: ["Submissions"],
        parameters: [
            new OA\Parameter(
                name: "id",
                in: "path",
                description: "Course ID the assignment belongs to",
                required: true,
                schema: new OA\Schema(type: "integer", example: 7)
            ),
            new OA\Parameter(
                name: "assignment_id",
                in: "path",
                description: "Assignment ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 57)
            ),
            new OA\Parameter(
                name: "submission_id",
                in: "path",
                description: "Submission ID",
                required: true,
                schema: new OA\Schema(type: "integer", example: 4182)
            )
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ["grade"],
                properties: [
                    new OA\Property(
                        property: "grade",
                        type: "number",
                        format: "float",
                        nullable: true,
                        description: "The grade, between 0 and the assignment's max_grade; null clears it",
                        example: 8.5
                    ),
                    new OA\Property(property: "grade_comments", type: "string", description: "Comments for the student (HTML)", example: "<p>Clear argument; cite sources in section 2.</p>"),
                    new OA\Property(property: "notify", type: "boolean", description: "Send the student an e-mail about the grade", default: false, example: true)
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: "Submission graded",
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: "data", ref: "#/components/schemas/Submission"),
                        new OA\Property(property: "meta", ref: "#/components/schemas/Meta")
                    ]
                )
            ),
            new OA\Response(response: 403, description: "Access denied - teaching rights required for this course", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 404, description: "Course, assignment or submission not found", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 422, description: "Validation failed, or the assignment is graded elsewhere", content: new OA\JsonContent(ref: "#/components/schemas/Error")),
            new OA\Response(response: 500, description: "Grading failed", content: new OA\JsonContent(ref: "#/components/schemas/Error"))
        ],
        security: [["bearerAuth" => ["submissions:update"]]]
    )]
    public function grade(Request $request, Response $response, array $args): Response
    {
        $courseId = (int)$args['id'];
        $assignmentId = (int)$args['assignment_id'];
        $submissionId = (int)$args['submission_id'];
        $user = $request->getAttribute('user');

        try {
            $course = $this->activeCourse($courseId);
            if (!$course) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Course', $courseId));
            }

            // Grading is a teacher's act: the same rights the assignments tool
            // asks for before it shows the grade form.
            if (!$this->isCourseEditor($user, $courseId)) {
                return $this->jsonError($response, 403, ErrorResponse::forbidden('Teaching rights required for this course'));
            }

            $assignment = $this->courseAssignment($assignmentId, $courseId);
            if (!$assignment) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Assignment', $assignmentId));
            }

            $row = $this->submissionRow($assignmentId, $submissionId);
            if (!$row) {
                return $this->jsonError($response, 404, ErrorResponse::notFound('Submission', $submissionId));
            }

            // A grade that comes from the criterion choices, the reviewers or
            // Turnitin would be overwritten here, and would overwrite them.
            $gradingType = (int) $assignment->grading_type;
            if ((int) $assignment->assignment_type === ASSIGNMENT_TYPE_TURNITIN
                    || in_array($gradingType, self::UNGRADABLE_GRADING_TYPES, true)) {
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'This assignment is graded by its rubric, peer review or Turnitin and cannot be graded through the API'
                ));
            }

            $body = $request->getParsedBody();
            if (!is_array($body)) {
                $body = [];
            }

            $unknown = array_diff(array_keys($body), self::GRADE_FIELDS);
            if ($unknown) {
                return $this->jsonError($response, 422, ErrorResponse::validationError(
                    'Unknown field(s) in request body',
                    ['unknown' => array_values($unknown), 'accepted' => self::GRADE_FIELDS]
                ));
            }

            [$grade, $comments, $notify, $errors] = $this->validateGradeRequest($body, $assignment);

            if ($errors) {
                return $this->jsonError($response, 422, ErrorResponse::validationError('Grade data is invalid', $errors));
            }

            // The grade is written on the submission's first row, as the tool
            // does: that is the row the listing reports and the one the gradebook
            // and the log read from. Clearing a grade puts the date column back
            // to its default, the tool's own marker for "not graded yet".
            $written = $grade === null
                ? \Database::get()->query(
                    "UPDATE assignment_submit
                        SET grade = NULL, grade_comments = ?s, grade_submission_date = ?s, grade_submission_ip = ?s
                      WHERE id = ?d",
                    $comments, self::NEVER_GRADED, $this->clientIp(), (int) $row->id)
                : \Database::get()->query(
                    "UPDATE assignment_submit
                        SET grade = ?f, grade_comments = ?s, grade_submission_date = NOW(), grade_submission_ip = ?s
                      WHERE id = ?d",
                    $grade, $comments, $this->clientIp(), (int) $row->id);

            if ($written === null || $written->affectedRows <= 0) {
                throw new \RuntimeException('the grade could not be written to submission ' . $row->id);
            }

            $this->updateGradebook($assignment, $row, $grade);

            $this->recordLog($user, $courseId, MODULE_ID_ASSIGN, LOG_MODIFY, [
                'id' => (int) $row->id,
                'title' => $assignment->title,
                'grade' => $grade,
                'comments' => $comments,
            ]);

            if ($notify) {
                // The grade is committed by now: a mail that cannot be sent is
                // logged, not turned into a failed request.
                try {
                    $this->notifyGrade($course, $assignment, $row, $grade, $comments, $user);
                } catch (\Throwable $mail) {
                    error_log('API v2 grade notification failed (course ' . $courseId
                        . ', submission ' . $row->id . '): ' . $mail->getMessage());
                }
            }

            $graded = $this->submissionRow($assignmentId, (int) $row->id);

            $responseData = [
                'data' => $this->formatSubmission($graded, $assignment, $this->filesOfSubmission($assignmentId, $graded)),
                'meta' => $this->meta(),
            ];

            $response->getBody()->write(json_encode($responseData));
            return $response->withHeader('Content-Type', 'application/json');

        } catch (\Throwable $e) {
            error_log('API v2 grading failed (course ' . $courseId . ', submission ' . $submissionId . '): ' . $e->getMessage());

            return $this->jsonError($response, 500, ErrorResponse::internalError('Failed to grade the submission'));
        }
    }

    // ------------------------------------------------------------ grading helpers

    /**
     * What a grade request asks for: the grade, the comments and whether to
     * write, with the errors around them.
     *
     * The range and the scale values are what the assignments tool enforces on
     * its grade form (submit_grade_comments() in modules/work/functions.php):
     * 0 to max_grade, and one of the scale's values when the assignment is
     * graded on a scale. A null grade is allowed and clears the submission.
     *
     * @return array{0: float|null, 1: string, 2: bool, 3: array<string, list<string>>}
     */
    private function validateGradeRequest(array $body, object $assignment): array
    {
        $errors = [];

        // A cleared grade, which the tool's own empty grade field produces.
        $grade = null;
        if (!array_key_exists('grade', $body)) {
            $errors['grade'][] = 'The grade field is required';
        } elseif ($body['grade'] !== null && $body['grade'] !== '') {
            if (!is_numeric($body['grade'])) {
                $errors['grade'][] = 'The grade must be a number';
            } else {
                $grade = (float) $body['grade'];
                $maxGrade = (float) $assignment->max_grade;

                if ($grade < 0 || $grade > $maxGrade) {
                    $errors['grade'][] = 'grade must be between 0 and ' . $this->number($maxGrade);
                } elseif ((int) $assignment->grading_type === ASSIGNMENT_SCALING_GRADE) {
                    $values = array_column(
                        $this->gradingScale($assignment, (int) $assignment->course_id) ?? [], 'value');
                    if ($values !== [] && !in_array($grade, $values, true)) {
                        $errors['grade'][] = 'grade must be one of the grading scale values: '
                            . implode(', ', array_map([$this, 'number'], $values));
                    }
                }
            }
        }

        // Comments travel as the tool's editor sends them: HTML.
        $comments = '';
        if (array_key_exists('grade_comments', $body) && $body['grade_comments'] !== null) {
            if (is_string($body['grade_comments'])) {
                $comments = trim($body['grade_comments']);
            } else {
                $errors['grade_comments'][] = 'The grade comments must be a string';
            }
        }

        $notify = filter_var($body['notify'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($notify === null) {
            $errors['notify'][] = 'The notify flag must be true or false';
            $notify = false;
        }

        return [$grade, $comments, (bool) $notify, $errors];
    }

    /**
     * The gradebook entry the tool updates after a grade: the grade as a
     * fraction of the assignment's maximum, for the submitter, or for every
     * member of the group when the assignment is submitted by groups.
     *
     * A cleared grade is passed on as null, which is what makes
     * update_gradebook_book() drop the entry instead of recording a zero.
     */
    private function updateGradebook(object $assignment, object $row, ?float $grade): void
    {
        global $course_id;

        require_once 'modules/gradebook/functions.php';

        $course_id = (int) $assignment->course_id;
        $maxGrade = (float) $assignment->max_grade;
        $assignmentId = (int) $assignment->id;

        if ($maxGrade <= 0) {
            return;
        }

        $fraction = $grade === null ? null : $grade / $maxGrade;

        if ((int) $assignment->group_submissions && !empty($row->group_id)) {
            $members = \Database::get()->queryArray(
                "SELECT user_id FROM group_members WHERE group_id = ?d",
                (int) $row->group_id
            );
            foreach ($members ?: [] as $member) {
                update_gradebook_book((int) $member->user_id, $assignmentId, $fraction, GRADEBOOK_ACTIVITY_ASSIGNMENT);
            }

            return;
        }

        update_gradebook_book((int) $row->uid, $assignmentId, $fraction, GRADEBOOK_ACTIVITY_ASSIGNMENT);
    }

    /**
     * The e-mail the assignments tool sends when a teacher asks to be notified:
     * the same subject, the same message and the same link, to the student, or
     * to every member of the group.
     *
     * The strings are read through load_lang_strings(), which evaluates the
     * language file's own variables; the tool's own sender cannot be reused
     * because it takes the sender from $_SESSION, which an API request has none
     * of. A caller who is a person signs the mail; a service account signs it
     * with the platform's name.
     */
    private function notifyGrade(object $course, object $assignment, object $row, ?float $grade, string $comments, array $user): void
    {
        require_once 'include/sendMail.inc.php';

        $variables = ['langWorkEmailSubject', 'langWorkEmailMessage', 'langComments',
                      'langGradebookGrade', 'langLinkFollows'];

        $language = (string) ($course->lang ?? '');
        $text = load_lang_strings($language, $variables);
        if ($text === [] && $language !== 'en') {
            $text = load_lang_strings('en', $variables);
        }
        if ($text === []) {
            // No language file to write the notice in: grading stands, the mail
            // is the only thing skipped.
            return;
        }

        $title = (string) $assignment->title;
        $subject = sprintf($text['langWorkEmailSubject'], $title);
        $link = rtrim((string) get_config('base_url'), '/')
            . '/modules/work/index.php?course=' . urlencode((string) $course->code)
            . '&id=' . (int) $assignment->id;

        $gradeComments = '';
        if ($comments !== '') {
            $gradeComments = "<div><strong>" . $text['langComments'] . ": </strong>$comments<br><br></div>\n";
        }

        $body = "<!-- Header Section -->
    <div id='mail-header'>
        <br>
        <div>
            <div id='header-title'>"
                . sprintf($text['langWorkEmailMessage'], $title, (string) $course->title) . "</a></div>
        </div>
    </div>";

        $body .= "<!-- Body Section -->
    <div id='mail-body'>
        <br>
        <div><b>" . $text['langGradebookGrade'] . ": </b> <span class='left-space'>"
            . $this->number($grade) . "</span></div><br>
        $gradeComments
        " . $text['langLinkFollows'] . " <a href='$link'>$link</a>
    </div>";

        $plainBody = html2text($body);

        if ((int) $assignment->group_submissions && !empty($row->group_id)) {
            $recipients = \Database::get()->queryArray(
                "SELECT u.givenname, u.surname, u.email
                   FROM user u JOIN group_members m ON m.user_id = u.id
                  WHERE m.group_id = ?d",
                (int) $row->group_id
            );
        } else {
            $recipients = \Database::get()->queryArray(
                "SELECT givenname, surname, email FROM user WHERE id = ?d",
                (int) $row->uid
            );
        }

        [$fromName, $fromAddress] = $this->noticeSender($user);

        foreach ($recipients ?: [] as $recipient) {
            send_mail_multipart(
                $fromName,
                $fromAddress,
                trim($recipient->givenname . ' ' . $recipient->surname),
                $recipient->email,
                $subject,
                $plainBody,
                $body
            );
        }
    }

    /**
     * Who a grade notification goes out as: the caller when it is a person, the
     * platform otherwise. send_mail_multipart() falls back to the configured
     * sender address on its own when this one is unusable.
     *
     * @return array{0: string, 1: string}
     */
    private function noticeSender(array $user): array
    {
        if (!ServiceAccounts::isServiceAccount($user) && !empty($user['id'])) {
            $caller = $this->row("SELECT givenname, surname, email FROM user WHERE id = ?d", (int) $user['id']);
            if ($caller) {
                $name = trim($caller->givenname . ' ' . $caller->surname);

                return [$name !== '' ? $name : (string) $caller->username, (string) $caller->email];
            }
        }

        return [(string) ($GLOBALS['siteName'] ?? ''), ''];
    }

    // ------------------------------------------------------------- formatting

    /**
     * The fields the assignment list carries.
     */
    private function formatAssignmentSummary(object $assignment): array
    {
        return [
            'id' => (int) $assignment->id,
            'title' => (string) $assignment->title,
            'assignment_type' => self::ASSIGNMENT_TYPES[(int) $assignment->assignment_type] ?? 'eclass',
            'submission_type' => self::SUBMISSION_TYPES[(int) $assignment->submission_type] ?? 'file',
            'grading_type' => self::GRADING_TYPES[(int) $assignment->grading_type] ?? 'numeric',
            'max_grade' => (float) $assignment->max_grade,
            'group_submissions' => (bool) $assignment->group_submissions,
            'deadline' => $this->isoDateTime($assignment->deadline),
        ];
    }

    /**
     * The assignment detail: the list fields plus what only one assignment
     * needs -- its brief, its language, how many files it takes, the scale it
     * is graded on and the teacher's attachment.
     */
    private function formatAssignment(object $assignment, object $course): array
    {
        $data = $this->formatAssignmentSummary($assignment);
        $courseId = (int) $assignment->course_id;

        $data['course_id'] = $courseId;
        $data['description'] = trim((string) $assignment->description) !== ''
            ? (string) $assignment->description
            : null;
        $data['language'] = trim((string) $course->lang) !== '' ? (string) $course->lang : null;
        $data['max_files'] = $this->maxFiles($assignment);
        $data['grading_scale'] = $this->gradingScale($assignment, $courseId);
        $data['late_submission'] = (bool) $assignment->late_submission;
        $data['file'] = $this->formatAssignmentFile($assignment);
        $data['submissions_url'] = $this->apiPath('/courses/' . $courseId
            . '/assignments/' . (int) $assignment->id . '/submissions');

        return $data;
    }

    /**
     * The teacher's attachment, or null when the assignment carries none.
     */
    private function formatAssignmentFile(object $assignment): ?array
    {
        $path = trim((string) $assignment->file_path);
        if ($path === '' || (string) $assignment->file_name === '') {
            return null;
        }

        return [
            'name' => (string) $assignment->file_name,
            'size' => $this->fileSize($this->workPath((string) $this->courseCodeOf((int) $assignment->course_id)) . '/admin_files/' . $path),
            'mime_type' => $this->mimeType((string) $assignment->file_name),
            'url' => $this->apiPath('/courses/' . (int) $assignment->course_id
                . '/assignments/' . (int) $assignment->id . '/file'),
        ];
    }

    /**
     * One submission, as every submission endpoint reports it.
     *
     * @param object           $row   the submission's first assignment_submit row, joined with the
     *                                submitter's name and its group's name
     * @param object           $assignment the assignment it belongs to, for the deadline
     * @param list<object>     $files its rows that carry a file, in submission order
     */
    private function formatSubmission(object $row, object $assignment, array $files): array
    {
        $groupId = $row->group_id === null ? null : (int) $row->group_id;
        $deadline = $this->isoDateTime($assignment->deadline);
        $submittedAt = $this->isoDateTime($row->submission_date);

        $formatted = [];
        foreach (array_values($files) as $index => $file) {
            $formatted[] = [
                'n' => $index + 1,
                'name' => (string) $file->file_name,
                'size' => $this->fileSize($this->workPath($this->courseCodeOf((int) $assignment->course_id))
                    . '/' . trim((string) $file->file_path)),
                'mime_type' => $this->mimeType((string) $file->file_name),
                'url' => $this->apiPath('/courses/' . (int) $assignment->course_id
                    . '/assignments/' . (int) $assignment->id
                    . '/submissions/' . (int) $row->id . '/files/' . ($index + 1)),
            ];
        }

        return [
            'id' => (int) $row->id,
            'assignment_id' => (int) $row->assignment_id,
            'user' => [
                'id' => (int) $row->uid,
                'username' => $row->username ?? null,
                'first_name' => $row->givenname ?? null,
                'last_name' => $row->surname ?? null,
            ],
            'group' => $groupId === null ? null : ['id' => $groupId, 'name' => (string) ($row->group_name ?? '')],
            'submitted_at' => $submittedAt,
            'late' => $this->isLate($submittedAt, $deadline),
            'text' => ($row->submission_text ?? '') !== '' && $row->submission_text !== null
                ? (string) $row->submission_text
                : null,
            'student_comment' => (string) ($row->comments ?? ''),
            'files' => $formatted,
            'grade' => $row->grade === null ? null : (float) $row->grade,
            'grade_comments' => ($row->grade_comments ?? '') !== '' ? (string) $row->grade_comments : null,
            'graded_at' => $this->isoDate($row->grade_submission_date ?? null),
        ];
    }

    /**
     * The grading scale's options, when the assignment is graded on a scale.
     *
     * @return list<array{label: string, value: float|null}>|null
     */
    private function gradingScale(object $assignment, int $courseId): ?array
    {
        if ((int) $assignment->grading_type !== ASSIGNMENT_SCALING_GRADE || empty($assignment->grading_scale_id)) {
            return null;
        }

        $scale = $this->row(
            "SELECT scales FROM grading_scale WHERE id = ?d AND course_id = ?d",
            (int) $assignment->grading_scale_id, $courseId
        );
        if (!$scale) {
            return null;
        }

        // Stored serialized by the grading scales page; no objects from it.
        $items = is_string($scale->scales) ? unserialize($scale->scales, ['allowed_classes' => false]) : false;
        if (!is_array($items)) {
            return null;
        }

        $options = [];
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['scale_item_name'])) {
                continue;
            }
            $options[] = [
                'label' => (string) $item['scale_item_name'],
                'value' => isset($item['scale_item_value']) ? (float) $item['scale_item_value'] : null,
            ];
        }

        return $options === [] ? null : $options;
    }

    /**
     * How many files the submission takes, which the assignment table records
     * nowhere of its own: one for a single file, none for online text, and
     * unlimited -- null -- for several.
     */
    private function maxFiles(object $assignment): ?int
    {
        return match ((int) $assignment->submission_type) {
            self::SUBMISSION_TEXT => 0,
            self::SUBMISSION_MULTIPLE_FILES => null,
            default => 1,
        };
    }

    /**
     * The response meta block.
     */
    private function meta(): array
    {
        return [
            'version' => Version::API,
            'generated_at' => date('c'),
        ];
    }

    /**
     * The response pagination block.
     */
    private function pagination(int $page, int $limit, int $total): array
    {
        return [
            'current_page' => $page,
            'total_pages' => $limit > 0 ? (int) ceil($total / $limit) : 0,
            'total_results' => $total,
            'per_page' => $limit,
        ];
    }

    // --------------------------------------------------------------- lookups

    /**
     * The course, when it exists and is not inactive.
     */
    private function activeCourse(int $courseId): ?object
    {
        return $this->row("SELECT id, code, title, lang FROM course WHERE id = ?d AND visible != ?d",
            $courseId, COURSE_INACTIVE);
    }

    /**
     * An assignment of this course.
     */
    private function courseAssignment(int $assignmentId, int $courseId): ?object
    {
        return $this->row("SELECT * FROM assignment WHERE id = ?d AND course_id = ?d",
            $assignmentId, $courseId);
    }

    /**
     * One submission of an assignment, as the first row of its (uid, group_id)
     * set, joined with the submitter and its group.
     *
     * A submission of several files is several rows; whichever of them the id
     * belongs to, the submission it identifies is the same one, and its first
     * row is the one that carries the grade. Passing an id the listing never
     * handed out therefore still answers, with the id it would have handed out.
     */
    private function submissionRow(int $assignmentId, int $submissionId): ?object
    {
        $row = $this->row(
            "SELECT id, uid, assignment_id, group_id FROM assignment_submit WHERE id = ?d AND assignment_id = ?d",
            $submissionId, $assignmentId
        );
        if (!$row) {
            return null;
        }

        $first = $row->group_id === null
            ? $this->row("SELECT MIN(id) AS id FROM assignment_submit
                            WHERE assignment_id = ?d AND uid = ?d AND group_id IS NULL",
                $assignmentId, (int) $row->uid)
            : $this->row("SELECT MIN(id) AS id FROM assignment_submit
                           WHERE assignment_id = ?d AND uid = ?d AND group_id = ?d",
                $assignmentId, (int) $row->uid, (int) $row->group_id);

        return $this->loadSubmission($assignmentId, (int) ($first->id ?? $row->id));
    }

    /**
     * A submission row with the submitter's name and its group's name, as the
     * listing reads them too.
     */
    private function loadSubmission(int $assignmentId, int $rowId): ?object
    {
        $row = $this->row(
            "SELECT s.id, s.uid, s.assignment_id, s.submission_date, s.submission_text, s.comments,
                    s.grade, s.grade_comments, s.grade_submission_date, s.group_id,
                    u.username, u.givenname, u.surname, g.name AS group_name
               FROM assignment_submit s
               LEFT JOIN user u ON u.id = s.uid
               LEFT JOIN `group` g ON g.id = s.group_id
              WHERE s.id = ?d AND s.assignment_id = ?d",
            $rowId, $assignmentId
        );

        return $row ?: null;
    }

    /**
     * Every file of the submissions the given rows belong to, keyed by
     * submissionKey(), in submission order.
     *
     * One query for the whole page: the rows of a submission of several files
     * share uid and group_id, so the page's pairs select them all, and no
     * submission is fetched one at a time.
     *
     * @param list<object> $rows one row per submission
     * @return array<string, list<object>>
     */
    private function filesOfSubmissions(int $assignmentId, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $conditions = [];
        $params = [$assignmentId];
        foreach ($rows as $row) {
            $params[] = (int) $row->uid;
            if ($row->group_id === null) {
                $conditions[] = '(uid = ?d AND group_id IS NULL)';
            } else {
                $conditions[] = '(uid = ?d AND group_id = ?d)';
                $params[] = (int) $row->group_id;
            }
        }

        $files = \Database::get()->queryArray(
            "SELECT uid, group_id, file_path, file_name
               FROM assignment_submit
              WHERE assignment_id = ?d
                AND file_path <> ''
                AND (" . implode(' OR ', $conditions) . ")
              ORDER BY uid, id",
            ...$params
        );

        $grouped = [];
        foreach ($files ?: [] as $file) {
            $grouped[$this->submissionKey($file)][] = $file;
        }

        return $grouped;
    }

    /**
     * The files of one submission, in submission order.
     *
     * @return list<object>
     */
    private function filesOfSubmission(int $assignmentId, object $row): array
    {
        return $this->filesOfSubmissions($assignmentId, [$row])[$this->submissionKey($row)] ?? [];
    }

    /**
     * The key that identifies a submission: the student and, when there is one,
     * the group it was submitted for.
     */
    private function submissionKey(object $row): string
    {
        return (int) $row->uid . '|' . ($row->group_id === null ? '' : (int) $row->group_id);
    }

    /**
     * The course's assignments work directory, where a submission's file_path
     * is relative to (modules/work/functions.php, submit_work()).
     */
    private function workPath(string $courseCode): string
    {
        global $webDir;

        return rtrim($webDir, '/') . '/courses/' . $courseCode . '/work';
    }

    /**
     * The course code of a course, remembered for the rest of the request: the
     * submissions of a page and the files of those submissions all need it, and
     * it is the same course every time.
     */
    private function courseCodeOf(int $courseId): string
    {
        if (!isset($this->courseCodes[$courseId])) {
            $course = $this->row("SELECT code FROM course WHERE id = ?d", $courseId);
            $this->courseCodes[$courseId] = (string) ($course->code ?? '');
        }

        return $this->courseCodes[$courseId];
    }

    // ------------------------------------------------------------- row reads

    /**
     * One row of a query, as an object, or null when the query matched none.
     *
     * Every row read goes through here because Database::querySingle() documents
     * its result as an array while handing back the row as an object
     * (modules/db/database.php, querySingleI passes Database::$OBJ), so the type
     * is stated in exactly one place instead of being guessed at each call.
     *
     * @return object|null
     */
    private function row(string $statement, mixed ...$parameters): ?object
    {
        /** @var object|null */
        $result = \Database::get()->querySingle($statement, ...$parameters);

        return $result ?: null;
    }

    // ------------------------------------------------------------- file output

    /**
     * Stream a stored file to the client as an attachment.
     *
     * The body is a stream over the file rather than a string of its bytes, so a
     * large submission does not have to fit in memory; the platform's own
     * send_file_to_client() writes with header() and readfile(), which does not
     * suit a PSR-7 response.
     *
     * @throws \RuntimeException when the file is not readable
     */
    private function streamFile(Response $response, string $path, string $name): Response
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            throw new \RuntimeException('the file ' . $path . ' is not readable');
        }

        // The path is built from a column the platform writes, but a '..' in it
        // would still walk out of the course's directory.
        if (str_contains($path, '..') || !str_starts_with(realpath($path) ?: '', realpath(dirname($path)) ?: '')) {
            throw new \RuntimeException('the file ' . $path . ' lies outside the course directory');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException('the file ' . $path . ' could not be opened');
        }

        require_once 'include/lib/forcedownload.php';   // get_mime_type()

        return $response
            ->withBody(\GuzzleHttp\Psr7\Utils::streamFor($handle))
            ->withHeader('Content-Type', $this->mimeType($name))
            ->withHeader('Content-Disposition', 'attachment; ' . $this->disposition($name))
            ->withHeader('Content-Length', (string) filesize($path));
    }

    /**
     * A Content-Disposition filename: ASCII as it is, and anything else through
     * RFC 5987's encoded-word form, with a stripped ASCII fallback for clients
     * that read only the plain parameter.
     */
    private function disposition(string $name): string
    {
        $name = trim($name) !== '' ? trim($name) : 'download';

        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $name);
        if (preg_match('/^[\x20-\x7E]*$/', $name)) {
            return 'filename="' . $escaped . '"';
        }

        $ascii = preg_filter('/[^\x20-\x7E]/', '', $name) ?? '';

        return "filename*=UTF-8''" . rawurlencode($name) . '; filename="' . $ascii . '"';
    }

    /**
     * The file's size, null when it is gone from the disk: the metadata is worth
     * reporting even then, and the download endpoint answers 404 on its own.
     */
    private function fileSize(string $path): ?int
    {
        return is_file($path) ? (int) filesize($path) : null;
    }

    /**
     * The file's MIME type, from its name, as the platform reports it.
     */
    private function mimeType(string $name): string
    {
        require_once 'include/lib/forcedownload.php';   // get_mime_type()

        return get_mime_type($name) ?: 'application/octet-stream';
    }

    // ------------------------------------------------------------- access

    /**
     * Whether the caller can reach the course at all. A service account got
     * here only by holding the route's scope, and reaches the courses of its
     * course limit.
     */
    private function hasAccessToCourse($user, int $courseId): bool
    {
        if (ServiceAccounts::isServiceAccount($user)) {
            return CourseLimit::allowsCourse($user, $courseId);
        }

        if (($user['role'] ?? null) === 'admin') {
            return true;
        }

        $enrollment = $this->row(
            "SELECT 1 FROM course_user WHERE user_id = ?d AND course_id = ?d",
            (int) ($user['id'] ?? 0), $courseId
        );

        return (bool) $enrollment;
    }

    /**
     * Whether the caller may act on the course's submissions: a course teacher
     * or editor of it. Admins and service tokens count too, the latter having
     * passed RequireScopes and the course limit.
     */
    private function isCourseEditor($user, int $courseId): bool
    {
        if (ServiceAccounts::isServiceAccount($user)) {
            return CourseLimit::allowsCourse($user, $courseId);
        }

        if (($user['role'] ?? null) === 'admin') {
            return true;
        }

        $enrollment = $this->row(
            "SELECT 1 FROM course_user WHERE user_id = ?d AND course_id = ?d AND (status = ?d OR editor = ?d)",
            (int) ($user['id'] ?? 0), $courseId, USER_TEACHER, USER_TEACHER
        );

        return (bool) $enrollment;
    }

    /**
     * The WHERE clause and its parameters keeping the assignments the caller may
     * see: everything for a course teacher, editor, admin or service token, and
     * for anyone else the active assignments targeted at them -- the student
     * query of display_assignments() in modules/work/functions.php.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function visibilityCondition($user, int $courseId): array
    {
        $where = 'a.course_id = ?d';
        $params = [$courseId];

        if ($this->isCourseEditor($user, $courseId)) {
            return [$where, $params];
        }

        $userId = (int) ($user['id'] ?? 0);
        $where .= ' AND a.active = 1
                      AND (a.assign_to_specific = 0
                        OR EXISTS (SELECT 1 FROM assignment_to_specific s
                                    WHERE s.assignment_id = a.id AND s.user_id = ?d)
                        OR EXISTS (SELECT 1 FROM assignment_to_specific s
                                     JOIN group_members gm ON gm.group_id = s.group_id
                                     JOIN `group` g ON g.id = gm.group_id AND g.course_id = a.course_id
                                    WHERE s.assignment_id = a.id AND s.group_id != 0 AND gm.user_id = ?d))';

        return [$where, array_merge($params, [$userId, $userId])];
    }

    /**
     * Whether one assignment is visible to the caller, through the same rule as
     * the listing: active for anyone who is not teaching the course, and
     * targeted at them directly or through one of their groups in the course.
     */
    private function isVisibleTo(object $assignment, $user, int $courseId): bool
    {
        if ($this->isCourseEditor($user, $courseId)) {
            return true;
        }

        if (!empty($assignment->assign_to_specific) === false) {
            return (bool) $assignment->active;
        }

        $userId = (int) ($user['id'] ?? 0);
        $targeted = $this->row(
            "SELECT 1 FROM assignment_to_specific s
              WHERE s.assignment_id = ?d
                AND (s.user_id = ?d
                  OR (s.group_id != 0 AND EXISTS (SELECT 1
                                                    FROM group_members gm
                                                    JOIN `group` g ON g.id = gm.group_id
                                                    AND g.course_id = ?d
                                                   WHERE gm.group_id = s.group_id AND gm.user_id = ?d)))",
            (int) $assignment->id, $userId, $courseId, $userId
        );

        return $targeted !== null;
    }

    // ------------------------------------------------------------- small helpers

    /**
     * The page and page size a request asks for, clamped to what the listing
     * serves -- the same handling the user listing gives its own page and limit.
     *
     * @return array{0: int, 1: int}
     */
    private function paging(array $query): array
    {
        $page = max(1, (int) ($query['page'] ?? 1));
        $limit = min(self::MAX_LIMIT, max(1, (int) ($query['limit'] ?? self::DEFAULT_LIMIT)));

        return [$page, $limit];
    }

    /**
     * The API path the caller is on, of a route under it: the assignments live
     * under /courses/{id}/assignments, whichever prefix the platform serves them
     * from.
     */
    private function apiPath(string $suffix): string
    {
        $basePath = defined('API_V2_BASE_PATH') ? API_V2_BASE_PATH : '/api/v2';

        return rtrim($basePath, '/') . $suffix;
    }

    /**
     * A datetime column as ISO 8601 in the platform's timezone, null when the
     * column holds none.
     */
    private function isoDateTime(mixed $value): ?string
    {
        if ($value === null || $value === '' || str_starts_with((string) $value, '0000-00-00')) {
            return null;
        }

        $timestamp = strtotime((string) $value);

        return $timestamp === false ? null : date('c', $timestamp);
    }

    /**
     * A date column as YYYY-MM-DD, null when it holds none -- including the
     * default grade_submission_date carries before anything was graded.
     */
    private function isoDate(mixed $value): ?string
    {
        if ($value === null || $value === '' || in_array((string) $value, ['0000-00-00', self::NEVER_GRADED], true)) {
            return null;
        }

        $timestamp = strtotime((string) $value);

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }

    /**
     * Whether a submission came in after the deadline. An assignment without one
     * is never late.
     */
    private function isLate(?string $submittedAt, ?string $deadline): bool
    {
        if ($deadline === null || $submittedAt === null) {
            return false;
        }

        $submitted = strtotime($submittedAt);
        $due = strtotime($deadline);

        return $submitted !== false && $due !== false && $submitted > $due;
    }

    /**
     * A number as it reads in a message: 10 rather than 10.0.
     */
    private function number(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $formatted = (string) (float) $value;

        return str_contains($formatted, '.') ? rtrim(rtrim($formatted, '0'), '.') : $formatted;
    }

    /**
     * The address of the caller, for the grade record. REMOTE_ADDR and not
     * Log::get_client_ip(): the latter takes forwarding headers on trust, and
     * this one is written to the database as a fact.
     */
    private function clientIp(): string
    {
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
    }

    /**
     * The course log entry, with the user id a service token has none of.
     */
    private function recordLog(array $user, int $courseId, int $moduleId, int $action, array $details): void
    {
        $userId = 0;
        if (!ServiceAccounts::isServiceAccount($user) && !empty($user['id'])) {
            $userId = (int) $user['id'];
        }

        \Log::record($courseId, $moduleId, $action, $details, $userId);
    }

    /**
     * The write/withStatus/withHeader trio the other controllers repeat inline.
     */
    private function jsonError(Response $response, int $status, array $error): Response
    {
        $response->getBody()->write(json_encode($error));

        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }
}