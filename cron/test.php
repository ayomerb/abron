<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Схема самолета</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background: #0a1628;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .aircraft-container {
            background: linear-gradient(180deg, #1a2a4a 0%, #2a3a5a 100%);
            border-radius: 30px;
            padding: 30px 40px 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.6);
            border: 2px solid rgba(255, 255, 255, 0.05);
            max-width: 950px;
            width: 100%;
        }

        /* ===== САМОЛЕТ (горизонтальный) ===== */
        .aircraft {
            position: relative;
            display: flex;
            flex-direction: column;
        }

        /* ===== НОС САМОЛЕТА (слева) ===== */
        .aircraft-nose {
            position: absolute;
            left: -20px;
            top: 50%;
            transform: translateY(-50%);
            width: 40px;
            height: 80px;
            background: linear-gradient(90deg, #4a6a8a, #2a4a6a);
            clip-path: polygon(0% 50%, 100% 0%, 100% 100%);
            border-radius: 20px 0 0 20px;
            border: 2px solid rgba(255, 255, 255, 0.05);
            z-index: 2;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .cockpit {
            width: 20px;
            height: 30px;
            background: linear-gradient(90deg, #5a8abf, #3a6a9a);
            border-radius: 10px 0 0 10px;
            border: 1px solid rgba(100, 180, 255, 0.2);
            box-shadow: inset 0 0 15px rgba(100, 180, 255, 0.1);
            position: relative;
        }

        .cockpit::after {
            content: '👨‍✈️';
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 0.6rem;
            opacity: 0.3;
        }

        /* ===== КРЫЛЬЯ ===== */
        .wings {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            width: 100%;
            height: 100%;
            pointer-events: none;
            z-index: 0;
        }

        .wing {
            position: absolute;
            width: 60px;
            height: 30px;
            background: rgba(60, 80, 110, 0.15);
            border-radius: 4px;
            border: 1px solid rgba(255, 255, 255, 0.03);
        }

        .wing-top {
            top: -15px;
            left: 30%;
            width: 100px;
            height: 20px;
            border-radius: 10px 10px 0 0;
            clip-path: polygon(0% 100%, 20% 0%, 80% 0%, 100% 100%);
        }

        .wing-bottom {
            bottom: -15px;
            left: 30%;
            width: 100px;
            height: 20px;
            border-radius: 0 0 10px 10px;
            clip-path: polygon(0% 0%, 20% 100%, 80% 100%, 100% 0%);
        }

        /* ===== ХВОСТ ===== */
        .tail {
            position: absolute;
            right: -15px;
            top: 50%;
            transform: translateY(-50%);
            width: 20px;
            height: 60px;
            background: linear-gradient(90deg, #2a4a6a, #1a3a5a);
            clip-path: polygon(0% 0%, 100% 20%, 100% 80%, 0% 100%);
            z-index: 2;
            border: 1px solid rgba(255, 255, 255, 0.03);
        }

        /* ===== ФЮЗЕЛЯЖ ===== */
        .fuselage {
            position: relative;
            background: linear-gradient(180deg, #3a5a7a, #2a4a6a, #3a5a7a);
            border-radius: 20px 10px 10px 20px;
            padding: 20px 30px 15px 50px;
            border: 2px solid rgba(255, 255, 255, 0.05);
            box-shadow: inset 0 -20px 40px rgba(0, 0, 0, 0.3);
            z-index: 1;
            margin-left: 30px;
            margin-right: 15px;
            min-height: 380px;
        }

        .aircraft-title {
            text-align: center;
            color: rgba(255, 255, 255, 0.12);
            font-size: 0.6rem;
            font-weight: 700;
            letter-spacing: 4px;
            text-transform: uppercase;
            margin-bottom: 8px;
            position: absolute;
            top: 4px;
            left: 50%;
            transform: translateX(-50%);
        }

        /* ===== РЯДЫ МЕСТ (горизонтально) ===== */
        .seats-container {
            display: flex;
            flex-direction: column;
            gap: 3px;
            padding-top: 20px;
        }

        .seat-row {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 2px 0;
            transition: all 0.2s;
        }

        .seat-row:hover {
            background: rgba(255, 255, 255, 0.02);
            border-radius: 4px;
        }

        .row-label {
            color: rgba(255, 255, 255, 0.15);
            font-size: 0.55rem;
            font-weight: 700;
            width: 20px;
            text-align: right;
            flex-shrink: 0;
            font-family: monospace;
        }

        .seat-group {
            display: flex;
            gap: 3px;
            padding: 2px 4px;
            border-radius: 4px;
            background: rgba(255, 255, 255, 0.02);
            flex: 1;
        }

        .seat-group-left {
            justify-content: flex-end;
        }

        .seat-group-right {
            justify-content: flex-start;
        }

        .aisle {
            width: 18px;
            min-width: 18px;
            text-align: center;
            color: rgba(255, 255, 255, 0.04);
            font-size: 0.5rem;
            flex-shrink: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
        }

        .aisle-icon {
            font-size: 0.5rem;
            opacity: 0.15;
        }

        /* ===== МЕСТА ===== */
        .seat {
            width: 30px;
            height: 30px;
            border-radius: 4px 4px 6px 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.45rem;
            font-weight: 700;
            color: rgba(255, 255, 255, 0.7);
            cursor: pointer;
            transition: all 0.2s ease;
            border: 1px solid rgba(255, 255, 255, 0.05);
            position: relative;
            user-select: none;
            flex-shrink: 0;
        }

        .seat .seat-number {
            font-size: 0.4rem;
            font-weight: 600;
            opacity: 0.8;
            line-height: 1.1;
            text-align: center;
        }

        .seat.free {
            background: linear-gradient(180deg, #3a7a4a, #2a5a3a);
            border-color: rgba(76, 175, 80, 0.25);
            box-shadow: 0 2px 6px rgba(76, 175, 80, 0.08);
        }

        .seat.free:hover {
            transform: scale(1.08);
            box-shadow: 0 4px 20px rgba(76, 175, 80, 0.3);
            border-color: rgba(76, 175, 80, 0.5);
            z-index: 10;
        }

        .seat.booked {
            background: linear-gradient(180deg, #7a3a3a, #5a2a2a);
            border-color: rgba(229, 57, 53, 0.25);
            opacity: 0.6;
            cursor: not-allowed;
        }

        .seat.booked .seat-number {
            opacity: 0.3;
        }

        .seat.selected {
            background: linear-gradient(180deg, #FF9800, #E65100);
            border-color: #FF9800;
            transform: scale(1.1);
            box-shadow: 0 0 20px rgba(255, 152, 0, 0.4);
            z-index: 20;
            animation: seatPulse 1.5s ease-in-out infinite;
        }

        @keyframes seatPulse {
            0%, 100% { box-shadow: 0 0 20px rgba(255, 152, 0, 0.4); }
            50% { box-shadow: 0 0 30px rgba(255, 152, 0, 0.15); }
        }

        /* ===== ВХОД ===== */
        .entry {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 10px;
            padding: 6px 0;
            border-top: 1px solid rgba(255, 255, 255, 0.03);
            color: rgba(255, 255, 255, 0.12);
            font-size: 0.6rem;
            font-weight: 600;
            letter-spacing: 2px;
        }

        .entry::before {
            content: '🚪';
            font-size: 0.8rem;
        }

        /* ===== ЛЕГЕНДА ===== */
        .legend {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            justify-content: center;
            margin-top: 12px;
            padding: 8px 20px;
            background: rgba(255, 255, 255, 0.02);
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.03);
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 6px;
            color: rgba(255, 255, 255, 0.4);
            font-size: 0.65rem;
            font-weight: 500;
        }

        .legend-item .dot {
            width: 12px;
            height: 12px;
            border-radius: 3px;
            flex-shrink: 0;
        }

        .legend-item .dot.free { background: linear-gradient(180deg, #3a7a4a, #2a5a3a); }
        .legend-item .dot.booked { background: linear-gradient(180deg, #7a3a3a, #5a2a2a); }
        .legend-item .dot.selected { background: linear-gradient(180deg, #FF9800, #E65100); }

        /* ===== БУКВЫ ВНИЗУ ===== */
        .letters-row {
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 4px 0 0;
            margin-top: 2px;
        }

        .letters-row .spacer {
            width: 20px;
            flex-shrink: 0;
        }

        .letters-row .letter-group {
            display: flex;
            gap: 3px;
            flex: 1;
            justify-content: flex-end;
            padding: 0 4px;
        }

        .letters-row .letter-group-right {
            justify-content: flex-start;
        }

        .letters-row .letter {
            width: 30px;
            text-align: center;
            color: rgba(255, 255, 255, 0.1);
            font-size: 0.45rem;
            font-weight: 600;
            flex-shrink: 0;
            letter-spacing: 1px;
        }

        .letters-row .aisle-spacer {
            width: 18px;
            min-width: 18px;
            flex-shrink: 0;
        }

        /* ===== КНОПКИ ===== */
        .aircraft-actions {
            display: flex;
            gap: 10px;
            justify-content: center;
            margin-top: 12px;
        }

        .aircraft-actions .btn {
            padding: 8px 28px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.3s;
        }

        .aircraft-actions .btn-primary {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }

        .aircraft-actions .btn-primary:hover {
            transform: scale(1.03);
            box-shadow: 0 4px 20px rgba(102, 126, 234, 0.3);
        }

        .aircraft-actions .btn-secondary {
            background: rgba(255, 255, 255, 0.05);
            color: rgba(255, 255, 255, 0.5);
            border: 1px solid rgba(255, 255, 255, 0.08);
        }

        .aircraft-actions .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.08);
        }

        /* ===== АДАПТИВНОСТЬ ===== */
        @media (max-width: 750px) {
            .aircraft-container {
                padding: 15px 15px 10px;
            }

            .fuselage {
                padding: 15px 12px 10px 30px;
                margin-left: 20px;
                min-height: 280px;
            }

            .aircraft-nose {
                left: -12px;
                width: 28px;
                height: 60px;
            }

            .cockpit {
                width: 14px;
                height: 22px;
            }

            .tail {
                right: -10px;
                width: 14px;
                height: 45px;
            }

            .seat {
                width: 22px;
                height: 22px;
            }

            .seat .seat-number {
                font-size: 0.3rem;
            }

            .row-label {
                font-size: 0.45rem;
                width: 15px;
            }

            .aisle {
                width: 12px;
                min-width: 12px;
            }

            .letters-row .letter {
                width: 22px;
                font-size: 0.35rem;
            }

            .letters-row .aisle-spacer {
                width: 12px;
                min-width: 12px;
            }

            .legend {
                gap: 12px;
                padding: 6px 12px;
            }

            .legend-item {
                font-size: 0.55rem;
            }

            .legend-item .dot {
                width: 10px;
                height: 10px;
            }

            .wing-top, .wing-bottom {
                width: 60px;
                height: 12px;
            }
        }

        @media (max-width: 500px) {
            .seat {
                width: 16px;
                height: 16px;
                border-radius: 2px 2px 3px 3px;
            }

            .seat .seat-number {
                font-size: 0.2rem;
            }

            .row-label {
                font-size: 0.35rem;
                width: 12px;
            }

            .aisle {
                width: 8px;
                min-width: 8px;
            }

            .letters-row .letter {
                width: 16px;
                font-size: 0.3rem;
            }

            .letters-row .aisle-spacer {
                width: 8px;
                min-width: 8px;
            }

            .fuselage {
                padding: 12px 8px 8px 20px;
                margin-left: 14px;
                min-height: 220px;
            }

            .aircraft-nose {
                left: -8px;
                width: 20px;
                height: 45px;
            }

            .cockpit {
                width: 10px;
                height: 16px;
            }

            .tail {
                right: -8px;
                width: 10px;
                height: 35px;
            }

            .aircraft-actions .btn {
                padding: 6px 16px;
                font-size: 0.7rem;
            }

            .aircraft-title {
                font-size: 0.4rem;
                letter-spacing: 2px;
            }
        }
    </style>
</head>
<body>
    <div class="aircraft-container">
        <div class="aircraft">

            <!-- ===== НОС (СЛЕВА) ===== -->
            <div class="aircraft-nose">
                <div class="cockpit"></div>
            </div>

            <!-- ===== ХВОСТ (СПРАВА) ===== -->
            <div class="tail"></div>

            <!-- ===== КРЫЛЬЯ ===== -->
            <div class="wings">
                <div class="wing wing-top"></div>
                <div class="wing wing-bottom"></div>
            </div>

            <!-- ===== ФЮЗЕЛЯЖ ===== -->
            <div class="fuselage">
                <div class="aircraft-title">BOEING 737-800</div>

                <!-- ===== РЯДЫ МЕСТ (горизонтально, ряд 1 сверху) ===== -->
                <div class="seats-container">
                    <?php for ($row = 1; $row <= 15; $row++): ?>
                    <div class="seat-row">
                        <span class="row-label"><?= $row ?></span>

                        <!-- ЛЕВАЯ СТОРОНА (A B C) -->
                        <div class="seat-group seat-group-left">
                            <?php foreach (['A', 'B', 'C'] as $col): 
                                $seatNumber = $row . $col;
                                $status = (($row + ord($col)) % 3 === 0) ? 'booked' : 'free';
                            ?>
                                <div class="seat <?= $status ?>" data-seat="<?= $seatNumber ?>">
                                    <span class="seat-number"><?= $seatNumber ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- ПРОХОД -->
                        <div class="aisle">
                            <span class="aisle-icon">🚶</span>
                        </div>

                        <!-- ПРАВАЯ СТОРОНА (D E F) -->
                        <div class="seat-group seat-group-right">
                            <?php foreach (['D', 'E', 'F'] as $col): 
                                $seatNumber = $row . $col;
                                $status = (($row + ord($col)) % 4 === 0) ? 'booked' : 'free';
                            ?>
                                <div class="seat <?= $status ?>" data-seat="<?= $seatNumber ?>">
                                    <span class="seat-number"><?= $seatNumber ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endfor; ?>
                </div>

                <!-- ===== БУКВЫ ВНИЗУ ===== -->
                <div class="letters-row">
                    <span class="spacer"></span>
                    <div class="letter-group">
                        <span class="letter">A</span>
                        <span class="letter">B</span>
                        <span class="letter">C</span>
                    </div>
                    <div class="aisle-spacer"></div>
                    <div class="letter-group letter-group-right">
                        <span class="letter">D</span>
                        <span class="letter">E</span>
                        <span class="letter">F</span>
                    </div>
                </div>

                <!-- ===== ВХОД ===== -->
                <div class="entry">
                    <span>ВХОД</span>
                    <span>🚪</span>
                </div>
            </div>

            <!-- ===== ЛЕГЕНДА ===== -->
            <div class="legend">
                <span class="legend-item">
                    <span class="dot free"></span> Свободно
                </span>
                <span class="legend-item">
                    <span class="dot booked"></span> Занято
                </span>
                <span class="legend-item">
                    <span class="dot selected"></span> Выбрано
                </span>
            </div>

            <!-- ===== КНОПКИ ===== -->
            <div class="aircraft-actions">
                <button class="btn btn-primary" onclick="alert('Вы выбрали места!')">✅ Подтвердить</button>
                <button class="btn btn-secondary" onclick="location.reload()">🔄 Сбросить</button>
            </div>
        </div>
    </div>

    <script>
        document.querySelectorAll('.seat.free').forEach(seat => {
            seat.addEventListener('click', function() {
                if (this.classList.contains('selected')) {
                    this.classList.remove('selected');
                    return;
                }
                document.querySelectorAll('.seat.selected').forEach(s => s.classList.remove('selected'));
                this.classList.add('selected');
            });
        });
    </script>
</body>
</html>