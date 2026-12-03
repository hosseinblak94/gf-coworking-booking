(function ($) {
    "use strict";

    var config = window.GFCB_OCCUPANCY || {};
    var root = $("#gfcb-overview-occupancy");

    if (!root.length) {
        return;
    }

    var state = {
        zoom: "week",
        focus: config.today || "",
        calendarId: 0,
        calendarType: "",
        previous: "",
        next: "",
        density: "normal",
        search: "",
        hideEmpty: false,
        monthFocus: config.today || "",
        monthPrevious: "",
        monthNext: ""
    };

    var request = null;
    var monthRequest = null;
    var lastMapData = null;
    var searchTimer = null;
    var refreshTimer = null;
    var mapLoadedOnce = false;
    var monthLoadedOnce = false;
    var palette = [
        "#4f46e5",
        "#0891b2",
        "#059669",
        "#d97706",
        "#db2777",
        "#7c3aed",
        "#dc2626",
        "#2563eb"
    ];

    function escapeHtml(value) {
        return $("<div>").text(String(value || "")).html();
    }

    function faNumber(value) {
        return String(value || 0).replace(/\d/g, function (digit) {
            return "۰۱۲۳۴۵۶۷۸۹"[Number(digit)];
        });
    }

    function currentPersianTime() {
        try {
            return new Intl.DateTimeFormat(
                "fa-IR",
                {
                    hour: "2-digit",
                    minute: "2-digit",
                    second: "2-digit",
                    hour12: false
                }
            ).format(
                new Date()
            );

        } catch (error) {
            var date = new Date();

            return faNumber(
                String(date.getHours()).padStart(2, "0")
                + ":"
                + String(date.getMinutes()).padStart(2, "0")
                + ":"
                + String(date.getSeconds()).padStart(2, "0")
            );
        }
    }

    function updateLastRefresh() {
        if (
            !mapLoadedOnce
            && !monthLoadedOnce
        ) {
            return;
        }

        root.find(".gfcb-occupancy-updated b").text(
            currentPersianTime()
        );
    }

    function refreshAll(force) {
        if (document.hidden) {
            return;
        }

        fetchMonth(
            !!force
        );

        fetchMap(
            !!force
        );
    }

    function startAutoRefresh() {
        window.clearInterval(
            refreshTimer
        );

        refreshTimer = window.setInterval(
            function () {
                if (!document.hidden) {
                    refreshAll(false);
                }
            },
            Math.max(
                30000,
                Number(
                    config.refreshInterval
                    || 60000
                )
            )
        );
    }

    function loading(active) {
        root.find(".gfcb-occupancy-loading").prop("hidden", !active);
        root.toggleClass("is-loading", active);
    }

    function showError(message) {
        var box = root.find(".gfcb-occupancy-error");

        if (!message) {
            box.prop("hidden", true).empty();
            return;
        }

        box.text(message).prop("hidden", false);
    }

    function updateCalendarOptions() {
        var select = root.find(".gfcb-occupancy-calendar");
        var current = Number(select.val() || 0);

        select.find("option[data-type]").each(function () {
            var option = $(this);
            var matches = !state.calendarType
                || option.attr("data-type") === state.calendarType;

            option.prop("hidden", !matches);
        });

        if (
            current > 0
            && select.find("option:selected").prop("hidden")
        ) {
            select.val("0");
            state.calendarId = 0;
        }
    }

    function fetchMap(force) {
        force = !!force;
        if (request && request.readyState !== 4) {
            request.abort();
        }

        loading(true);
        showError("");

        request = $.post(config.ajaxUrl, {
            action: config.mapAction,
            nonce: config.nonce,
            zoom: state.zoom,
            focus: state.focus,
            calendar_id: state.calendarId,
            calendar_type: state.calendarType,
            force: force ? 1 : 0
        }).done(function (response) {
            if (
                !response
                || !response.success
                || !response.data
            ) {
                showError(
                    response
                    && response.data
                    && response.data.message
                        ? response.data.message
                        : "دریافت نقشه اشغال ناموفق بود."
                );

                return;
            }

            try {
                renderMap(
                    response.data
                );

                mapLoadedOnce = true;

                updateLastRefresh();

            } catch (error) {
                if (
                    window.console
                    && typeof window.console.error === "function"
                ) {
                    window.console.error(
                        "GFCB occupancy render error:",
                        error
                    );
                }

                showError(
                    "نمایش نقشه اشغال با خطا مواجه شد. جزئیات خطا در Console مرورگر ثبت شد."
                );
            }

        }).fail(function (xhr, status) {
            if (status === "abort") {
                return;
            }

            if (
                window.console
                && typeof window.console.error === "function"
            ) {
                window.console.error(
                    "GFCB occupancy AJAX error:",
                    {
                        status: status,
                        httpStatus: xhr
                            ? xhr.status
                            : 0,
                        responseText: xhr
                            ? xhr.responseText
                            : ""
                    }
                );
            }

            var message = "ارتباط با سرور برای دریافت نقشه اشغال ناموفق بود.";

            if (
                xhr
                && xhr.responseJSON
                && xhr.responseJSON.data
                && xhr.responseJSON.data.message
            ) {
                message = xhr.responseJSON.data.message;
            }

            showError(
                message
            );

        }).always(function () {
            loading(false);
        });
    }
    
    function fetchMonth(force) {
        force = !!force;
        if (monthRequest && monthRequest.readyState !== 4) {
            monthRequest.abort();
        }

        root.find(".gfcb-occupancy-month-loading").prop("hidden", false);
        root.find(".gfcb-occupancy-month-error").prop("hidden", true).empty();

        monthRequest = $.post(config.ajaxUrl, {
            action: config.monthAction,
            nonce: config.nonce,
            focus: state.monthFocus,
            calendar_id: state.calendarId,
            calendar_type: state.calendarType,
            force: force ? 1 : 0
        }).done(function (response) {
            if (
                !response
                || !response.success
                || !response.data
            ) {
                root.find(".gfcb-occupancy-month-error")
                    .text(
                        response
                        && response.data
                        && response.data.message
                            ? response.data.message
                            : "دریافت تقویم ماهانه ناموفق بود."
                    )
                    .prop("hidden", false);

                return;
            }

            renderMonth(
                response.data
            );

            monthLoadedOnce = true;

            updateLastRefresh();
        }).fail(function (xhr, status) {
            if (status !== "abort") {
                root.find(".gfcb-occupancy-month-error")
                    .text("ارتباط با سرور برای دریافت تقویم ماهانه ناموفق بود.")
                    .prop("hidden", false);
            }
        }).always(function () {
            root.find(".gfcb-occupancy-month-loading").prop("hidden", true);
        });
    }

    function renderMonth(data) {
        var month = data.month || {};
        var navigation = data.navigation || {};
        var days = Array.isArray(data.days)
            ? data.days
            : [];

        state.monthPrevious = navigation.previous || "";
        state.monthNext = navigation.next || "";

        root.find(".gfcb-occupancy-month-title").text(
            faNumber(
                month.label || ""
            )
        );

        var grid = root.find(".gfcb-occupancy-month-grid");
        grid.empty();

        var firstCol = Number(
            month.first_col
            || 0
        );

        for (
            var spacer = 0;
            spacer < firstCol;
            spacer++
        ) {
            grid.append(
                "<span class=\"gfcb-occupancy-month-spacer\"></span>"
            );
        }

        days.forEach(function (day) {
            var jalali = day.jalali || {};

            var reservationCount = Number(
                day.reservation_count
                || 0
            );

            var availableCount = Number(
                day.available_calendar_count
                || 0
            );

            var actionCount = Number(
                day.action_count
                || 0
            );

            var isHoliday = !!day.is_official_holiday;
            var isWeekend = !!day.is_weekend;

            var holidayTitle = String(
                day.holiday_title
                || ""
            );

            var className = "gfcb-occupancy-month-day is-"
                + escapeHtml(
                    day.load_level
                    || "free"
                )
                + " temporal-"
                + escapeHtml(
                    day.temporal
                    || "future"
                );

            if (isHoliday) {
                className += " is-official-holiday";
            }

            if (isWeekend) {
                className += " is-weekend";
            }

            if (reservationCount > 0) {
                className += " has-reservations";
            }

            if (actionCount > 0) {
                className += " has-actions";
            }

            var titleParts = [
                faNumber(
                    jalali.full
                    || ""
                )
            ];

            if (holidayTitle) {
                titleParts.push(
                    holidayTitle
                );
            }

            titleParts.push(
                faNumber(reservationCount)
                + " سفارش"
            );

            titleParts.push(
                faNumber(availableCount)
                + " تقویم دارای ظرفیت"
            );

            var button = $(
                "<button type=\"button\" class=\""
                + className
                + "\" data-gdate=\""
                + escapeHtml(day.gdate || "")
                + "\" title=\""
                + escapeHtml(
                    titleParts
                        .filter(Boolean)
                        .join(" — ")
                )
                + "\">"

                + "<span class=\"gfcb-occupancy-month-day-head\">"
                + "<b>"
                + faNumber(jalali.day || 0)
                + "</b>"
                + (
                    day.temporal === "today"
                        ? "<em>امروز</em>"
                        : ""
                )
                + "</span>"

                + (
                    holidayTitle
                        ? "<span class=\"gfcb-occupancy-month-holiday\" title=\""
                            + escapeHtml(holidayTitle)
                            + "\">"
                            + escapeHtml(
                                isHoliday
                                    ? holidayTitle
                                    : "جمعه"
                            )
                            + "</span>"
                        : ""
                )

                + (
                    reservationCount > 0
                        ? "<span class=\"gfcb-occupancy-month-metrics\">"

                            + "<span class=\"gfcb-occupancy-month-metric is-booking\">"
                            + "<b>"
                            + faNumber(reservationCount)
                            + "</b>"
                            + "<small>سفارش</small>"
                            + "</span>"

                            + "<span class=\"gfcb-occupancy-month-metric is-capacity\">"
                            + "<b>"
                            + faNumber(availableCount)
                            + "</b>"
                            + "<small>ظرفیت آزاد</small>"
                            + "</span>"

                            + "</span>"

                        : (
                            availableCount > 0
                                ? "<span class=\"gfcb-occupancy-month-free\">"
                                    + faNumber(availableCount)
                                    + " تقویم آزاد"
                                    + "</span>"
                                : "<span class=\"gfcb-occupancy-month-unavailable\">بدون ظرفیت</span>"
                        )
                )

                + (
                    actionCount > 0
                        ? "<span class=\"gfcb-occupancy-month-action\">"
                            + faNumber(actionCount)
                            + " نیازمند اقدام"
                            + "</span>"
                        : ""
                )

                + "</button>"
            );

            grid.append(
                button
            );
        });
    }

    function updateNavigationLabels() {
        var labels = {
            day: {
                previous: "روز قبل",
                next: "روز بعد"
            },

            week: {
                previous: "هفته قبل",
                next: "هفته بعد"
            },

            month: {
                previous: "ماه قبل",
                next: "ماه بعد"
            },

            season: {
                previous: "فصل قبل",
                next: "فصل بعد"
            }
        };

        var current = labels[state.zoom]
            || labels.week;

        root.find(".gfcb-occupancy-prev").text(
            current.previous
        );

        root.find(".gfcb-occupancy-next").text(
            current.next
        );
    }

    function renderMap(data) {
        lastMapData = data;

        state.previous = data.navigation
            ? data.navigation.previous || ""
            : "";

        state.next = data.navigation
            ? data.navigation.next || ""
            : "";

        updateNavigationLabels();

        root.find(".gfcb-occupancy-period-label").text(
            data.range && data.range.label
                ? data.range.label
                : ""
        );

        renderSummary(data.summary || {});

        var board = root.find(".gfcb-occupancy-board");
        board.empty();

        var calendars = Array.isArray(data.calendars)
            ? data.calendars
            : [];

        if (!calendars.length) {
            board.html(
                "<div class=\"gfcb-occupancy-empty\">"
                + "در بازه انتخاب‌شده تقویمی برای نمایش وجود ندارد."
                + "</div>"
            );

            return;
        }

        calendars.forEach(function (calendarData, index) {
            var calendar = calendarData.calendar || {};
            var name = String(calendar.name || "");
            var events = Array.isArray(calendarData.events)
                ? calendarData.events
                : [];

            if (
                state.search
                && name.toLowerCase().indexOf(state.search) === -1
                && !events.some(function (event) {
                    return String(event.booking_number || "")
                            .toLowerCase()
                            .indexOf(state.search) !== -1
                        || String(event.customer_name || "")
                            .toLowerCase()
                            .indexOf(state.search) !== -1;
                })
            ) {
                return;
            }

            var summary = calendarData.summary || {};

            if (
                state.hideEmpty
                && Number(summary.used || 0) <= 0
            ) {
                return;
            }

            board.append(
                renderCalendar(
                    calendarData,
                    palette[index % palette.length]
                )
            );
        });

        if (!board.children().length) {
            board.html(
                "<div class=\"gfcb-occupancy-empty\">"
                + "موردی مطابق فیلترها پیدا نشد."
                + "</div>"
            );
        }
    }

    function renderSummary(summary) {
        [
            "reservation_count",
            "current_count",
            "future_count",
            "available",
            "needs_action_count"
        ].forEach(function (key) {
            root.find("[data-summary=\"" + key + "\"]").text(
                faNumber(Number(summary[key] || 0))
            );
        });
    }

    function renderCalendar(calendarData, color) {
        var calendar = calendarData.calendar || {};
        var rows = Array.isArray(calendarData.rows)
            ? calendarData.rows
            : [];

        var summary = calendarData.summary || {};

        var section = $(
            "<section class=\"gfcb-occupancy-calendar-block\"></section>"
        );

        section.css("--gfcb-calendar-color", color);

        var heading = $(
            "<div class=\"gfcb-occupancy-calendar-head\">"
            + "<div class=\"gfcb-occupancy-calendar-name\">"
            + "<i></i>"
            + "<div>"
            + "<strong>" + escapeHtml(calendar.name || "") + "</strong>"
            + "<span>" + escapeHtml(typeLabel(calendar.type)) + "</span>"
            + "</div>"
            + "</div>"
            + "<div class=\"gfcb-occupancy-calendar-stats\">"
            + "<span>"
            + faNumber(summary.reservation_count || 0)
            + " سفارش"
            + "</span>"
            + "<span>"
            + faNumber(summary.available || 0)
            + (
                String(calendar.axis_type || calendar.type) === "hourly"
                    ? " واحد آزاد"
                    : " ظرفیت آزاد"
            )
            + "</span>"
            + "</div>"
            + "</div>"
        );

        section.append(heading);

        if (!rows.length) {
            section.append(
                "<div class=\"gfcb-occupancy-empty\">اطلاعات موجودی در دسترس نیست.</div>"
            );

            return section;
        }

        var axis = Array.isArray(rows[0].cells)
            ? rows[0].cells
            : [];

        var scroller = $(
            "<div class=\"gfcb-occupancy-scroller\"></div>"
        );

        var axisType = String(
            calendar.axis_type
            || calendar.type
            || ""
        );

        scroller.append(
            renderAxis(
                axis,
                axisType
            )
        );

        rows.forEach(function (row) {
            scroller.append(
                renderRow(
                    row,
                    axis,
                    calendar,
                    axisType,
                    calendarData.events || [],
                    color
                )
            );
        });

        section.append(scroller);

        return section;
    }

    function renderAxis(axis, type) {
        var grid = $(
            "<div class=\"gfcb-occupancy-axis\"></div>"
        );

        grid.css(
            "--gfcb-axis-columns",
            Math.max(
                1,
                axis.length
            )
        );

        grid.append(
            "<div class=\"gfcb-occupancy-axis-title\">"
            + "واحد / بازه"
            + "</div>"
        );

        axis.forEach(function (cell) {
            var dateLabel = jalaliCellLabel(
                cell,
                type !== "hourly"
            );

            var label = dateLabel;

            if (
                cell.label
                && type === "hourly"
            ) {
                label = faNumber(
                    String(cell.label)
                );
            }

            if (
                cell.label
                && (
                    type === "weekly"
                    || type === "monthly"
                    || type === "month_summary"
                )
            ) {
                label = faNumber(
                    String(cell.label)
                );
            }

            if (
                type === "hourly"
                && cell.gdate
            ) {
                label = jalaliCellLabel(
                    cell,
                    true
                )
                    + " "
                    + faNumber(
                        String(
                            cell.label
                            || ""
                        )
                    );
            }

            var holidayTitle = String(
                cell.holiday_title
                || ""
            );

            var className = "gfcb-occupancy-axis-cell";

            if (cell.is_official_holiday) {
                className += " is-official-holiday";
            }

            if (cell.is_fixed_offday) {
                className += " is-fixed-offday";
            }

            if (cell.is_weekend) {
                className += " is-weekend";
            }

            var title = label;

            if (holidayTitle) {
                title += " — "
                    + holidayTitle;
            }

            grid.append(
                "<div class=\""
                + className
                + "\" title=\""
                + escapeHtml(title)
                + "\">"

                + "<span>"
                + escapeHtml(label)
                + "</span>"

                + (
                    holidayTitle
                        ? "<small>"
                            + escapeHtml(holidayTitle)
                            + "</small>"
                        : (
                            cell.is_fixed_offday
                                ? "<small>تعطیل</small>"
                                : ""
                        )
                )

                + "</div>"
            );
        });

        return grid;
    }

    function eventDateLabel(event) {
        var startJalali = event.start_date_jalali || {};
        var endJalali = event.end_date_jalali || {};

        var startDate = faNumber(
            startJalali.full
            || ""
        );

        var endDate = faNumber(
            endJalali.full
            || startJalali.full
            || ""
        );

        var dateLabel = startDate;

        if (
            startDate
            && endDate
            && startDate !== endDate
        ) {
            dateLabel = startDate
                + " تا "
                + endDate;
        }

        var startTime = faNumber(
            event.start_time
            || ""
        );

        var endTime = faNumber(
            event.end_time
            || ""
        );

        if (
            startTime
            && endTime
        ) {
            return dateLabel
                + " — "
                + startTime
                + " تا "
                + endTime;
        }

        return dateLabel;
    }

    function isCurrentHourlyCell(cell, calendar, axisType) {
        if (
            axisType !== "hourly"
            || String(
                cell.gdate
                || ""
            ) !== String(
                config.today
                || ""
            )
        ) {
            return false;
        }

        var currentTime = String(
            config.currentTime
            || ""
        );

        var slotStart = String(
            cell.slot_start
            || ""
        ).slice(0, 5);

        var slotEnd = String(
            cell.slot_end
            || ""
        ).slice(0, 5);

        if (
            !currentTime
            || !slotStart
            || !slotEnd
        ) {
            return false;
        }

        return currentTime >= slotStart
            && currentTime < slotEnd;
    }

    function renderRow(row, axis, calendar, axisType, events, color) {
        var wrapper = $(
            "<div class=\"gfcb-occupancy-row\"></div>"
        );

        wrapper.css(
            "--gfcb-axis-columns",
            Math.max(1, axis.length)
        );

        wrapper.append(
            "<div class=\"gfcb-occupancy-row-title\">"
            + "<strong>" + escapeHtml(row.label || "") + "</strong>"
            + "</div>"
        );

        var grid = $(
            "<div class=\"gfcb-occupancy-row-grid\"></div>"
        );

        grid.css(
            "--gfcb-axis-columns",
            Math.max(1, axis.length)
        );

        var keyIndex = {};

        axis.forEach(function (cell, index) {
            keyIndex[String(cell.key || "")] = index;

            var jalaliTitle = jalaliCellLabel(
                cell,
                true
            );

            var capacityTitle = "مصرف: "
                + faNumber(Number(cell.used || 0))
                + " | آزاد: "
                + faNumber(Number(cell.available || 0));

            var title = jalaliTitle
                ? jalaliTitle + " — " + capacityTitle
                : capacityTitle;

            var cellClass = "gfcb-occupancy-cell is-"
                + escapeHtml(
                    cell.state
                    || "unavailable"
                );

            if (cell.is_official_holiday) {
                cellClass += " is-official-holiday";
            }

            if (cell.is_fixed_offday) {
                cellClass += " is-fixed-offday";
            }

            if (cell.is_weekend) {
                cellClass += " is-weekend";
            }

            if (
                isCurrentHourlyCell(
                    cell,
                    calendar,
                    axisType
                )
            ) {
                cellClass += " is-current-time";
            }

            if (cell.holiday_title) {
                title += " — "
                    + String(
                        cell.holiday_title
                    );
            }

            grid.append(
                "<div class=\""
                + cellClass
                + "\" title=\""
                + escapeHtml(title)
                + "\">"
                + "<span>"
                + (
                    Number(cell.available || 0) > 0
                        ? faNumber(cell.available)
                        : ""
                )
                + "</span>"
                + "</div>"
            );
        });

        var matchingEvents = events.filter(function (event) {
            if (calendar.tier_inventory_mode !== "per_tier") {
                return true;
            }

            return Number(event.tier_index) === Number(row.tier_index);
        });

        var placedEvents = [];

        matchingEvents.forEach(function (event) {
            var placement = eventPlacement(
                event,
                axis,
                keyIndex,
                axisType
            );

            if (!placement) {
                return;
            }

            placedEvents.push({
                event: event,
                placement: placement
            });
        });

        placedEvents.sort(function (left, right) {
            if (left.placement.start !== right.placement.start) {
                return left.placement.start - right.placement.start;
            }

            return right.placement.span - left.placement.span;
        });

        var laneEnds = [];

        placedEvents.forEach(function (item) {
            var start = item.placement.start;
            var end = start + item.placement.span;
            var lane = 0;

            while (
                typeof laneEnds[lane] !== "undefined"
                && laneEnds[lane] > start
            ) {
                lane++;
            }

            laneEnds[lane] = end;
            item.lane = lane;
        });

        var laneCount = Math.max(
            1,
            laneEnds.length
        );

        grid.css(
            "--gfcb-event-lanes",
            laneCount
        );

        placedEvents.forEach(function (item) {
            var event = item.event;
            var placement = item.placement;
            var dateLabel = eventDateLabel(event);

            var eventTitle = [
                event.booking_number || "",
                event.customer_name || "",
                dateLabel
            ].filter(Boolean).join(" — ");

            var eventNode = $(
                "<button type=\"button\" class=\"gfcb-occupancy-event is-"
                + escapeHtml(event.temporal_status || "future")
                + (
                    event.needs_action
                        ? " needs-action"
                        : ""
                )
                + "\" data-reservation-id=\""
                + Number(event.reservation_id || 0)
                + "\" title=\""
                + escapeHtml(eventTitle)
                + "\">"
                + "<strong>"
                + escapeHtml(event.booking_number || "")
                + "</strong>"
                + "<span>"
                + escapeHtml(event.customer_name || "")
                + "</span>"
                + (
                    dateLabel
                        ? "<small>"
                            + escapeHtml(dateLabel)
                            + "</small>"
                        : ""
                )
                + "</button>"
            );

            eventNode.css({
                "--gfcb-event-start": placement.start,
                "--gfcb-event-span": placement.span,
                "--gfcb-event-color": color,
                "--gfcb-event-lane": item.lane + 2
            });

            grid.append(eventNode);
        });

        wrapper.append(grid);

        return wrapper;
    }

    function eventPlacement(event, axis, keyIndex, type) {
        var startKey = "";

        if (type === "hourly") {
            startKey = String(event.start_date || "")
                + " "
                + String(event.start_time || "")
                + ":00";

        } else if (type === "month_summary") {
            var startJalali = event.start_date_jalali || {};

            startKey = "jmonth:"
                + String(startJalali.year || "").padStart(4, "0")
                + "-"
                + String(startJalali.month || "").padStart(2, "0");

        } else {
            startKey = String(event.start_date || "");
        }

        var start = keyIndex[startKey];

        if (typeof start === "undefined") {
            if (
                type === "weekly"
                || type === "monthly"
            ) {
                start = keyIndex[
                    String(event.start_date || "")
                ];
            }
        }

        if (typeof start === "undefined") {
            return null;
        }

        var end = start + 1;

        if (type === "hourly") {
            var endKey = String(
                event.end_date
                || event.start_date
                || ""
            )
                + " "
                + String(event.end_time || "")
                + ":00";

            axis.forEach(function (cell, index) {
                if (
                    String(cell.key || "")
                    === endKey
                ) {
                    end = index;
                }
            });

            if (end <= start) {
                end = start
                    + Math.max(
                        1,
                        Number(
                            event.unit_count
                            || 1
                        )
                    );
            }

        } else if (type === "daily") {
            axis.forEach(function (cell, index) {
                var cellDate = String(
                    cell.gdate
                    || cell.anchor
                    || ""
                );

                if (
                    cellDate
                    && cellDate <= String(
                        event.end_date
                        || ""
                    )
                ) {
                    end = index + 1;
                }
            });

        } else if (type === "month_summary") {
            var eventEnd = String(
                event.end_date
                || event.start_date
                || ""
            );

            axis.forEach(function (cell, index) {
                var cellFrom = String(
                    cell.from
                    || cell.anchor
                    || ""
                );

                if (
                    cellFrom
                    && cellFrom <= eventEnd
                ) {
                    end = index + 1;
                }
            });
        }

        return {
            start: start + 1,
            span: Math.max(
                1,
                end - start
            )
        };
    }

    function typeLabel(type) {
        var labels = {
            hourly: "ساعتی",
            daily: "روزانه",
            weekly: "هفتگی",
            monthly: "ماهانه"
        };

        return labels[type] || type || "";
    }

    function jalaliCellLabel(cell, includeWeekday) {
        var jalali = cell && cell.jalali
            ? cell.jalali
            : {};

        var label = String(
            jalali.short
            || jalali.full
            || ""
        );

        if (
            includeWeekday
            && jalali.weekday
        ) {
            label = String(jalali.weekday)
                + " "
                + label;
        }

        return faNumber(label);
    }

    function fetchPreview(reservationId) {
        if (!reservationId) {
            return;
        }

        $.post(config.ajaxUrl, {
            action: config.previewAction,
            nonce: config.nonce,
            reservation_id: reservationId
        }).done(function (response) {
            if (
                response
                && response.success
                && response.data
                && response.data.reservation
            ) {
                openDrawer(
                    response.data.reservation
                );
            }
        });
    }



    function openDrawer(reservation) {
        var content = root.find(".gfcb-occupancy-drawer-content");

        content.html(
            "<span class=\"gfcb-occupancy-drawer-kicker\">جزئیات سریع سفارش</span>"
            + "<h3>" + escapeHtml(reservation.booking_number || "") + "</h3>"
            + drawerRow("مشتری", reservation.customer_name)
            + drawerRow("موبایل", reservation.customer_mobile)
            + drawerRow("تقویم", reservation.calendar_name)
            + drawerRow(
                "بازه رزرو",
                reservation.reservation_range_label
            )
            + drawerRow("تعداد افراد", faNumber(reservation.users_count))
            + drawerRow(
                "بازه رزرو",
                faNumber(
                    reservation.reservation_range_label
                    || "—"
                )
            )
            + drawerRow(
                "وضعیت سفارش",
                reservation.status_label
            )
            + (
                reservation.has_open_request
                    ? "<div class=\"gfcb-occupancy-drawer-alert\">درخواست باز مشتری</div>"
                    : ""
            )
            + "<a class=\"button button-primary\" href=\""
            + escapeHtml(reservation.detail_url || "#")
            + "\">مشاهده جزئیات سفارش</a>"
        );

        root.find(".gfcb-occupancy-drawer").prop("hidden", false);
        root.find(".gfcb-occupancy-drawer-backdrop").prop("hidden", false);
        root.addClass("drawer-open");
    }

    function drawerRow(label, value) {
        return "<div class=\"gfcb-occupancy-drawer-row\">"
            + "<span>" + escapeHtml(label) + "</span>"
            + "<b>" + escapeHtml(value || "—") + "</b>"
            + "</div>";
    }

    function closeDrawer() {
        root.find(".gfcb-occupancy-drawer").prop("hidden", true);
        root.find(".gfcb-occupancy-drawer-backdrop").prop("hidden", true);
        root.removeClass("drawer-open");
    }
    
    root.on("click", ".gfcb-occupancy-month-day", function () {
        var gdate = String(
            $(this).data("gdate")
            || ""
        );

        if (!gdate) {
            return;
        }

        state.focus = gdate;
        state.zoom = "day";

        root.find("[data-zoom]").removeClass("is-active");
        root.find("[data-zoom=\"day\"]").addClass("is-active");

        fetchMap();

        var board = root.find(".gfcb-occupancy-toolbar");

        if (board.length) {
            $("html, body").animate(
                {
                    scrollTop: Math.max(
                        0,
                        board.offset().top - 50
                    )
                },
                250
            );
        }
    });

    root.on("click", ".gfcb-occupancy-month-prev", function () {
        if (state.monthPrevious) {
            state.monthFocus = state.monthPrevious;
            fetchMonth();
        }
    });

    root.on("click", ".gfcb-occupancy-month-next", function () {
        if (state.monthNext) {
            state.monthFocus = state.monthNext;
            fetchMonth();
        }
    });

    root.on("click", ".gfcb-occupancy-month-today", function () {
        state.monthFocus = config.today || state.monthFocus;
        fetchMonth();
    });

    root.on("click", "[data-zoom]", function () {
        state.zoom = String($(this).data("zoom") || "week");

        root.find("[data-zoom]").removeClass("is-active");
        $(this).addClass("is-active");

        fetchMap();
    });

    root.on("change", ".gfcb-occupancy-type", function () {
        state.calendarType = String($(this).val() || "");
        state.calendarId = 0;

        root.find(".gfcb-occupancy-calendar").val("0");

        updateCalendarOptions();
        fetchMap();
        fetchMonth();
    });

    root.on("change", ".gfcb-occupancy-calendar", function () {
        state.calendarId = Number($(this).val() || 0);
        fetchMap();
        fetchMonth();
    });

    root.on("click", ".gfcb-occupancy-prev", function () {
        if (state.previous) {
            state.focus = state.previous;
            fetchMap();
        }
    });

    root.on("click", ".gfcb-occupancy-next", function () {
        if (state.next) {
            state.focus = state.next;
            fetchMap();
        }
    });

    root.on("click", ".gfcb-occupancy-today", function () {
        state.focus = config.today || state.focus;
        fetchMap();
    });

    root.on("click", "[data-density]", function () {
        state.density = String($(this).data("density") || "normal");

        root.find("[data-density]").removeClass("is-active");
        $(this).addClass("is-active");

        root.toggleClass(
            "is-compact",
            state.density === "compact"
        );
    });

    root.on("input", ".gfcb-occupancy-search", function () {
        var input = this;

        window.clearTimeout(
            searchTimer
        );

        searchTimer = window.setTimeout(function () {
            state.search = String(
                $(input).val()
                || ""
            )
                .trim()
                .toLowerCase();

            if (lastMapData) {
                renderMap(
                    lastMapData
                );
            }
        }, 180);
    });

    root.on("change", ".gfcb-occupancy-hide-empty", function () {
        state.hideEmpty = this.checked;

        if (lastMapData) {
            renderMap(
                lastMapData
            );
        }
    });

    root.on("click", ".gfcb-occupancy-event", function () {
        fetchPreview(
            Number($(this).data("reservation-id") || 0)
        );
    });

    root.on(
        "click",
        ".gfcb-occupancy-drawer-close, .gfcb-occupancy-drawer-backdrop",
        closeDrawer
    );

    root.on("click", ".gfcb-occupancy-refresh", function () {
        var button = $(this);

        button
            .prop("disabled", true)
            .addClass("is-refreshing");

        refreshAll(true);

        window.setTimeout(function () {
            button
                .prop("disabled", false)
                .removeClass("is-refreshing");
        }, 900);
    });

    root.on("click", ".gfcb-occupancy-month-toggle", function () {
        var button = $(this);

        var collapsed = !root.hasClass(
            "is-month-collapsed"
        );

        root.toggleClass(
            "is-month-collapsed",
            collapsed
        );

        button.attr(
            "aria-expanded",
            collapsed
                ? "false"
                : "true"
        );

        button.find("span:last").text(
            collapsed
                ? "بازکردن تقویم"
                : "جمع‌کردن"
        );

        button.find(".dashicons")
            .toggleClass(
                "dashicons-arrow-up-alt2",
                !collapsed
            )
            .toggleClass(
                "dashicons-arrow-down-alt2",
                collapsed
            );

        try {
            window.localStorage.setItem(
                "gfcb_occupancy_month_collapsed",
                collapsed
                    ? "1"
                    : "0"
            );
        } catch (error) {}
    });

    $(document).on(
        "visibilitychange",
        function () {
            if (!document.hidden) {
                refreshAll(false);
            }
        }
    );

    try {
        if (
            window.localStorage.getItem(
                "gfcb_occupancy_month_collapsed"
            ) === "1"
        ) {
            root.addClass(
                "is-month-collapsed"
            );

            root.find(".gfcb-occupancy-month-toggle")
                .attr(
                    "aria-expanded",
                    "false"
                )
                .find("span:last")
                .text("بازکردن تقویم");

            root.find(".gfcb-occupancy-month-toggle .dashicons")
                .removeClass("dashicons-arrow-up-alt2")
                .addClass("dashicons-arrow-down-alt2");
        }
    } catch (error) {}

    updateCalendarOptions();
    refreshAll(false);
    startAutoRefresh();

})(jQuery);
