$(function() {

	/**
	 * Noten-Chart liegt im Tab „Statistik“ (oft zunächst display:none → Flot 0×0).
	 */
	function initGradesChart() {
		$('#grades').each(function(index, component) {
			var $el = $(component);
			if (typeof $.plot !== 'function') {
				return;
			}
			var $pane = $el.closest('.tab-pane');
			var restore = false;
			if ($pane.length && !$el.is(':visible')) {
				$pane.css('display', 'block');
				restore = true;
			}
			try {
				var plotOpts = {
					xaxis: {
						tickSize: 1,
						tickDecimals: 0
					},
					yaxis: {
						min: 0,
						max: 6
					},
					lines: { show: true },
					points: { show: true },
					grid: {
						hoverable: true,
						borderColor: 'rgba(212, 175, 55, 0.2)',
						backgroundColor: 'rgba(0, 0, 0, 0.15)'
					}
				};
				if ($el.hasClass('pp-grades-chart')) {
					plotOpts.colors = ['#d4af37'];
				}
				$.plot($el, [$el.data('series')], plotOpts);
			} catch (e) {
			}
			if (restore) {
				$pane.css('display', '');
			}
		});
	}

	function initStatisticTabCharts() {
		setTimeout(initGradesChart, 50);
	}

	$('a[data-toggle="tab"][href="#statistic"]').on('shown shown.bs.tab', function() {
		initStatisticTabCharts();
	});

	if ($('#statistic').hasClass('active')) {
		initStatisticTabCharts();
	}

	if (window.location.hash === '#statistic') {
		setTimeout(function() {
			var $a = $('a[data-toggle="tab"][href="#statistic"]');
			if ($a.length && $.fn.tab) {
				$a.tab('show');
			} else {
				initStatisticTabCharts();
			}
		}, 0);
	}

	$(document).on('click', 'a[href="#statistic"]', function() {
		setTimeout(initGradesChart, 150);
	});

	setTimeout(initGradesChart, 400);
	
	var previousPoint = null;
	$("#grades").bind("plothover", function (event, pos, item) {

		if (item) {
			if (previousPoint != item.dataIndex) {

				previousPoint = item.dataIndex;

				$("#graphtooltip").remove();
				y = item.datapoint[1].toFixed(2);

				showGrpahTooltip(item.pageX, item.pageY, y);
			}
		} else {
			$("#graphtooltip").remove();
			previousPoint = null;
		}
	});
	
	var showGrpahTooltip = function(x, y, contents) {
		$("<div id='graphtooltip'>" + contents + "</div>").css({
			position: "absolute",
			display: "none",
			top: y - 30,
			left: x + 5,
			border: "1px solid #fdd",
			padding: "2px",
			"background-color": "#fee",
			opacity: 0.80
		}).appendTo("body").fadeIn(200);
	};
	
	/**
	 * Initialize Pie Charts
	 */
	$(document).ajaxComplete(function() {
		$('.pieChart').each(function(index, component) {
			initPieChart(component);
		});
	});
	
	var initPieChart = function(component) {
		if (typeof $.plot !== 'function') {
			return;
		}
		try {
			$.plot($(component), $(component).data('series'), {
			    series: {
			        pie: {
			            show: true,
			            radius: 1,
			            label: {
			                show: true,
			                radius: 0.8,
			                formatter: function(label, series){
		                        return '<div style="font-size:8pt;text-align:center;padding:2px;color:white;">'+ Math.round(series.percent)+'%</div>';
		                    },
			                background: {
			                    opacity: 0.5
			                }
			            }
			        }
			    },
			    legend: {
			        show: true,
			        position: 'se',
			        container: $(component).parent().find(".pieChartLabel")
			    }
			});
		} catch (e) {
		}
	};
	
	/**
	 * League history
	 */
	$('#leaguehistorychart').each(function(index, component) {
		$.plot("#leaguehistorychart", [$(component).data("series")], {
			   xaxis: {
				   tickSize: 1, 
				   tickDecimals: 0
			   },
			yaxis: {
				   min: 1,
				   tickDecimals: 0,
				   max: $(component).data("maxpos"),
				   transform: function(v) {
				        return -v;
				    },
				    inverseTransform: function(v) {
				        return -v;
				    }
			   },
			   lines: { show: true },
			   points: { show: true },
			   grid: {
					hoverable: true
				},
		});
	});
	$("#leaguehistorychart").bind("plothover", function (event, pos, item) {

		if (item) {
			if (previousPoint != item.dataIndex) {

				previousPoint = item.dataIndex;

				$("#graphtooltip").remove();
				y = item.datapoint[1];

				showGrpahTooltip(item.pageX, item.pageY, y);
			}
		} else {
			$("#graphtooltip").remove();
			previousPoint = null;
		}
	});
	

});
