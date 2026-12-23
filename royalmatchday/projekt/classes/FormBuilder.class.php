<?php
/******************************************************

This file is part of OpenWebSoccer-Sim.

OpenWebSoccer-Sim is free software: you can redistribute it
and/or modify it under the terms of the
GNU Lesser General Public License
as published by the Free Software Foundation, either version 3 of
the License, or any later version.

OpenWebSoccer-Sim is distributed in the hope that it will be
useful, but WITHOUT ANY WARRANTY;
without even the implied
warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
See the GNU Lesser General Public License for more details.

You should have received a copy of the GNU Lesser General Public
License along with OpenWebSoccer-Sim.
If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
* Creates form elements and validations for forms in the AdminCenter.
* Should not be used at the front page, because it gerates HTML code! Use templates and actions instead.
*
* @author Ingo Hofmann
*/

class FormBuilder {

    /**
    * Renders a new form element.
    *
    * @param I18n $i18n Messages context.
    * @param string $fieldId ID of field.
    * @param array $fieldInfo Field configuration asan array.
    * @param string $fieldValue existing field value.
    * @param string $labelKeyPrefix prefix of i18n message key to use. Message key = labelKeyPrefix + field ID.
    * @param string|null $labelOverride optionaler Label-Text statt Message (z. B. dynamische Positionsattribute).
    */
    public static function createFormGroup( $i18n, $fieldId, $fieldInfo, $fieldValue, $labelKeyPrefix, $labelOverride = null ) {
        $type = $fieldInfo[ 'type' ];
        $msgLabel = getMessage( $labelKeyPrefix . $fieldId );
        if ( is_string( $labelOverride ) && strlen( $labelOverride ) ) {
            $msgLabel = $labelOverride;
        }

        // convert date
        if ( $type == 'timestamp' && isset( $fieldInfo[ 'readonly' ] ) && $fieldInfo[ 'readonly' ] ) {
            $website = WebSoccer::getInstance();
            $dateFormat = getConfig( 'datetime_format' );

            // generate date
            if ( !strlen( $fieldValue ) ) {
                $fieldValue = date( $dateFormat );
            } else if ( is_numeric( $fieldValue ) ) {
                $fieldValue = date( $dateFormat, $fieldValue );
            }
            $type = 'text';
        } else if ( $type == 'date' && strlen( $fieldValue ) ) {
            if ( StringUtil::startsWith( $fieldValue, '0000' ) ) {
                $fieldValue = '';
            } else {
                $dateObj = DateTime::createFromFormat( 'Y-m-d', $fieldValue );
                if ( $dateObj !== FALSE ) {
                    $website = WebSoccer::getInstance();
                    $dateFormat = getConfig( 'date_format' );
                    $fieldValue = $dateObj->format( $dateFormat );
                }
            }
        }

        echo '<div class="mb-2" data-admin-field="'. escapeOutput($fieldId) .'">';

        $helpText = '';
        $inlineHelpKey = $labelKeyPrefix . $fieldId .'_help';
        if ( hasMessage( $inlineHelpKey ) ) {
            $skipHelp = ( is_string( $labelOverride ) && strlen( $labelOverride ) && preg_match( '/^pa_[1-8]$/', $fieldId ) );
            if ( ! $skipHelp ) {
                $helpText = '<div class="form-text">'.getMessage( $inlineHelpKey ).'</div>';
            }
        }

        if ( $type == 'boolean' ) {
            $normalizedFieldValue = strtolower((string) $fieldValue);
            // HTML sends "on" for checked checkboxes if no value is set (PHP then stores that as config value).
            // We therefore treat common checked values as "enabled".
            $isChecked = ( $fieldValue === '1' || $normalizedFieldValue === 'on' || $normalizedFieldValue === 'true' );
            echo '<div class="form-check">';
            echo '<input class="form-check-input" type="checkbox" id="'.$fieldId.'" name="'.$fieldId.'" value="1" '.( $isChecked ? 'checked' : '' ).'>';
            echo '<label class="form-check-label" for="'.$fieldId.'">';
            echo escapeOutput( $msgLabel );
            echo '</label>';
            echo '</div>';
            echo $helpText;
        } else {
            $labelOutput = escapeOutput( $msgLabel );
            if ( isset( $fieldInfo[ 'required' ] ) && $fieldInfo[ 'required' ] == 'true' ) {
                $labelOutput = '<strong>'. $labelOutput . '</strong>';
                if (defined('OWSPRO_ADMIN_SESSION') && OWSPRO_ADMIN_SESSION) {
                    $labelOutput .= ' <span class="required-mark" aria-hidden="true">*</span>';
                }
            }
            echo '<label class=\'control-label\' for=\''. $fieldId . '\'>'. $labelOutput . '</label>';
            echo '<div class=\'controls\'>';

            switch ( $type ) {
                // select from foreign DB table
                case 'foreign_key':
                self::createForeignKeyField( $i18n, $fieldId, $fieldInfo, $fieldValue );
                break;

                // textarea
                case 'html':
                case 'textarea':
                $class = 'input-xxlarge';
                if ( $type == 'html' ) {
                    $class = 'htmleditor';
                }
                $taVal = ($fieldValue !== null && $fieldValue !== '') ? escapeOutput($fieldValue) : '';
                echo '<textarea class="form-control '.$class.'" rows="10" placeholder="Leave a comment here" id="'.$fieldId.'" name="'.$fieldId.'">'.$taVal.'</textarea>';
                break;

                // date and time picker
                case 'timestamp':
                $website = WebSoccer::getInstance();
                $dateFormat = getConfig( 'date_format' );
                if ( !$fieldValue ) {
                    $fieldValue = getNowAsTimestamp();
                }

                // time picker
                echo '<div class=\'input-append date datepicker\'>';
                echo '<input type=\'text\' name=\''. $fieldId . '_date\' value=\''. date($dateFormat, $fieldValue) . '\' class=\'input-small\'>';
                echo '<span class=\'add-on\'><i class=\'icon-calendar\'></i></span>';
                echo '</div>';
                echo '<div class=\'input-append bootstrap-timepicker\'>';
                echo '<input type=\'text\' name=\''. $fieldId . '_time\' value=\''. date('H:i', $fieldValue) . '\' class=\'timepicker input-small\'>';
                echo '<span class=\'add-on\'><i class=\'icon-time\'></i></span>';
                echo '</div>';
                break;

                // single selection from dropdown
                case 'select':
                echo '<select '.(isset( $fieldInfo[ 'required' ] ) && $fieldInfo[ 'required' ] == 'true' ? 'required' : '').' class="form-select" id="'.$fieldId.'" name="'.$fieldId.'">';
                $selection = explode( ',', $fieldInfo[ 'selection' ] );
                $selectValue = $fieldValue;
                echo '<option></option>';
                foreach ( $selection as $selectItem ) {
                    $selectItem = trim( $selectItem );
                    echo '<option value=\''. $selectItem .'\'';
                    if ( $selectItem == $selectValue ) {
                        echo ' selected';
                    }
                    echo '>';
                    $label = $selectItem;
                    $optPrefix = isset( $fieldInfo['selectOptionKeyPrefix'] ) ? (string) $fieldInfo['selectOptionKeyPrefix'] : '';
                    if ( strlen( $optPrefix ) && hasMessage( $optPrefix . $selectItem ) ) {
                        $label = getMessage( $optPrefix . $selectItem );
                    } elseif ( hasMessage( 'option_' . $fieldId . '_' . $selectItem ) ) {
                        $label = getMessage( 'option_' . $fieldId . '_' . $selectItem );
                    } elseif ( hasMessage( 'option_' . $selectItem ) ) {
                        $label = getMessage( 'option_' . $selectItem );
                    }
                    echo $label . '</option>';
                }
                echo '</select>';
                break;

                // all kind of text fields
                default:
                if ( isset( $fieldInfo[ 'readonly' ] ) && $fieldInfo[ 'readonly' ] ) {
                    echo '<span class=\'uneditable-input\'>'. escapeOutput( $fieldValue ) .'</span>';
                } else {
                    $additionalAttrs = 'class="form-control" ';
                    $htmlType = $type;
                    if ( $type == 'file' && strlen( $fieldValue ) ) {
                        global $entity;
                        echo '[<a href=\'../uploads/' . $entity .'/'. escapeOutput($fieldValue) . '\' target=\'_blank\'>View</a>] ';
                    } else if ( $type == 'percent' ) {
                        $htmlType = 'number';
                        if ( preg_match( '/^pa_[1-8]$/', $fieldId ) ) {
                            $additionalAttrs .= ' min="1" max="99" ';
                        } else if ( $fieldId === 'potenzial' ) {
                            $additionalAttrs .= ' min="0" max="99" ';
                        } else {
                            $additionalAttrs .= ' min="0" ';
                        }
                    } else if ( $type == 'number' ) {
                        $additionalAttrs = 'class="form-control" ';
                    } else if ( $type == 'date' ) {
                        if ( $type == 'date' ) {
                            echo '<div class=\'input-append date datepicker\'>';
                        }

                        $htmlType = 'text';
                        $additionalAttrs = ' class=\'input-small form-control\' ';
                    } else if ( $type == 'tags' ) {
                        $additionalAttrs = ' class="input-tag form-control" data-provide="tag" ';
                    } else {
                        $additionalAttrs = ' class="form-control" placeholder=\''. getMessage($labelKeyPrefix . $fieldId) . '\' ';
                    }
                    echo '<input type=\''. $htmlType . '\' id=\''. $fieldId . '\' '. $additionalAttrs . 'name=\''. $fieldId . '\' value=\'';

						if ($type != 'password') {
							echo escapeOutput($fieldValue);
						}

						echo '\'';
                    if ( isset( $fieldInfo[ 'required' ] ) && $fieldInfo[ 'required' ] ) {
                        echo ' required';
                    }
                    echo '>';

                    if ( $type == 'date' ) {
                        echo '<span class=\'add-on\'><i class=\'icon-calendar\'></i></span></div>';
                    }
                }

            }

            if ( $type == 'percent' ) {
                echo ' % ';
            }
            echo $helpText;
            echo '</div>';
        }

        echo '</div>';
    }

    /**
    * Validates specified form field.
    *
    * @param I18n $i18n messages context.
    * @param string $fieldId ID of field.
    * @param array $fieldInfo field configuration.
    * @param string $fieldValue value to validate.
    * @param string $labelKeyPrefix label messages key prefix.
    * @throws Exception if validation failed.
    */
    public static function validateField( $i18n, $fieldId, $fieldInfo, $fieldValue, $labelKeyPrefix ) {
        $textLength = strlen( trim( $fieldValue ) );
        $isEmpty = !$textLength;
        if ( $fieldInfo[ 'type' ] != 'boolean' && $fieldInfo[ 'required' ] && $isEmpty ) {
            throw new Exception( sprintf( getMessage( 'validationerror_required' ), getMessage( $labelKeyPrefix . $fieldId ) ) );
        }

        if ( !$isEmpty ) {

            if ( $fieldInfo[ 'type' ] == 'text' && $textLength > 255 ) {
                throw new Exception( sprintf( getMessage( 'validationerror_text_too_long' ), getMessage( $labelKeyPrefix . $fieldId ) ) );
            }

            if ( $fieldInfo[ 'type' ] == 'email' && !filter_var( $fieldValue, FILTER_VALIDATE_EMAIL ) ) {
                throw new Exception( getMessage( 'validationerror_email' ) );
            }

            if ( $fieldInfo[ 'type' ] == 'url' && !filter_var( $fieldValue, FILTER_VALIDATE_URL ) ) {
                throw new Exception( sprintf( getMessage( 'validationerror_url' ), getMessage( $labelKeyPrefix . $fieldId ) ) );
            }

            if ( $fieldInfo[ 'type' ] == 'number' && !is_numeric( $fieldValue ) ) {
                throw new Exception( sprintf( getMessage( 'validationerror_number' ), getMessage( $labelKeyPrefix . $fieldId ) ) );
            }

            if ( $fieldInfo[ 'type' ] == 'percent' && filter_var( $fieldValue, FILTER_VALIDATE_INT ) === FALSE ) {
                throw new Exception( sprintf( getMessage( 'validationerror_percent' ), getMessage( $labelKeyPrefix . $fieldId ) ) );
            }

            if ( $fieldInfo[ 'type' ] == 'date' ) {
                $website = WebSoccer::getInstance();
                $format = getConfig( 'date_format' );
                if ( !DateTime::createFromFormat( $format, $fieldValue ) ) {
                    throw new Exception( sprintf( getMessage( 'validationerror_date' ), getMessage( $labelKeyPrefix . $fieldId ), $format ) );
                }
            }

        }

        // check with validator
        if ( isset( $fieldInfo[ 'validator' ] ) && strlen( $fieldInfo[ 'validator' ] ) ) {
            $website = WebSoccer::getInstance();
            $validator = new $fieldInfo[ 'validator' ]( $i18n, $website, $fieldValue );
            if ( !$validator->isValid() ) {
                throw new Exception( getMessage( $labelKeyPrefix . $fieldId ) . ': ' . $validator->getMessage() );
            }
        }

    }

    /**
    * Renders a selection field for a data table entry.
    * Up to 20 items will be displayed as usual selection box. Above as Autocomplete field.
    *
    * @param I18n $i18n Messages context.
    * @param string $fieldId ID of field.
    * @param array $fieldInfo assoc. array with at least keys 'entity', 'jointable' and 'labelcolumns'.
    * @param int $fieldValue pre-selected ID.
    */
    public static function createForeignKeyField( $i18n, $fieldId, $fieldInfo, $fieldValue ) {
        $website = WebSoccer::getInstance();
        $db = DbConnection::getInstance();
        $fromTable = $fieldInfo[ 'jointable' ];

		$vereinTableOnly = (strcasecmp( trim( (string) $fromTable ), 'verein' ) === 0);
		$u19YouthPicker = ( isset( $fieldInfo['youthdisplay'] ) && (string) $fieldInfo['youthdisplay'] === 'u19'
			&& $vereinTableOnly && class_exists( 'YouthPlayersDataService' ) );
		$whereCore = '1=1';
		if ( $u19YouthPicker ) {
			$whereCore = YouthPlayersDataService::vereinWhereSqlForYouthTeamAdmin( $db );
		}

        // count total items
        $result = $db->querySelect( 'COUNT(*) AS hits', $fromTable, $whereCore, '' );
        $items = $result->fetch_array();
        $result->free();

		// render usual selection box (hohe Schwelle: der pkpicker-Autocomplete ist für viele Admins unbrauchbar)
		$placeholder = getMessage( 'manage_select_placeholder' );
		if ( isset( $fieldInfo['placeholder'] ) && strlen( trim( (string) $fieldInfo['placeholder'] ) ) ) {
			$placeholder = (string) $fieldInfo['placeholder'];
		}
		if ( $items[ 'hits' ] <= 5000 ) {
            echo '<select '.( isset( $fieldInfo[ 'required' ] ) && $fieldInfo[ 'required' ] == 'true' ? 'required' : '').' class="form-select" id=\''. $fieldId . '\' name=\''. $fieldId . '\'>';
            echo '<option value=\'\'>' . escapeOutput( $placeholder ) . '</option>';

            $orderByCol = ( isset( $fieldInfo['youthdisplay'] ) && (string) $fieldInfo['youthdisplay'] === 'u19' )
                ? 'name'
                : $fieldInfo[ 'labelcolumns' ];
            $whereCondition = $whereCore . ' ORDER BY '. $orderByCol . ' ASC';
            $result = $db->querySelect( 'id, ' . $fieldInfo[ 'labelcolumns' ], $fromTable, $whereCondition, '', 2000 );
            while ( $row = $result->fetch_array() ) {
                $labels = explode( ',', $fieldInfo[ 'labelcolumns' ] );
                $label = '';
                $first = TRUE;
                foreach ( $labels as $labelColumn ) {
                    if ( !$first ) {
                        $label .= ' - ';
                    }
                    $first = FALSE;
                    $label .= $row[ trim( $labelColumn ) ];
                }
                if ( isset( $fieldInfo['youthdisplay'] ) && (string) $fieldInfo['youthdisplay'] === 'u19' && class_exists( 'YouthPlayersDataService' ) && $vereinTableOnly ) {
                    $label = YouthPlayersDataService::appendYouthTeamLabel( $label );
                }
                echo '<option value=\''. $row['id'] . '\'';
                if ( $fieldValue == $row[ 'id' ] ) {
                    echo ' selected';
                }
                echo '>'. escapeOutput( $label ) . '</option>';
            }
            $result->free();

            echo '</select>';

            // render AJAXified item picker
        } else {

            echo '<input type=\'hidden\' class=\'pkpicker\' id=\''. $fieldId . '\' name=\''. $fieldId . '\'
					value=\'' . $fieldValue . '\' data-dbtable=\''. $fieldInfo['jointable'] . '\' data-labelcolumns=\''. $fieldInfo['labelcolumns'] . '\' data-placeholder=\'' . escapeOutput( $placeholder ) . '\'>';

        }

        $linkedEntity=(string)($fieldInfo['entity']??'');
        if (defined('OWSPRO_ADMIN_SESSION') && OWSPRO_ADMIN_SESSION) {
            global $acVisible;
            if ($linkedEntity!=='' && (!isset($acVisible) || isset($acVisible['manage|'.$linkedEntity]))) {
                echo ' <a class="ac-related-add" href="?site=manage&amp;entity='.rawurlencode($linkedEntity).'&amp;show=add">'
                    .'<i class="fa-solid fa-plus" aria-hidden="true"></i> '.escapeOutput(getMessage('manage_add')).' ('
                    .escapeOutput(getMessage('entity_'.$linkedEntity)).')</a>';
            }
        } else {
		echo ' <a href="?site=manage&amp;entity=' . escapeOutput($fieldInfo['entity']) . '&amp;show=add" title="' . escapeOutput(getMessage('manage_add')) . '"><i class="fa-solid fa-plus"></i></a>';
        }
    }

}
?>
